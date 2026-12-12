<?php
declare(strict_types=1);
ini_set('display_errors', '0');
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
if (session_status() === PHP_SESSION_NONE) {
    session_name('PJMC_STUDENT_SESSION');
    session_set_cookie_params(['lifetime' => 2592000, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
$id = (int)($_SESSION['student_id'] ?? 0);
if ($id <= 0) {
    header('Location: /student/login.php', true, 303);
    exit;
}
if (empty($_SESSION['pjmc_universe_csrf'])) $_SESSION['pjmc_universe_csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['pjmc_universe_csrf'];
session_write_close();
try {
    require __DIR__.'/../config.php';
    if (!isset($conn) || !($conn instanceof PDO)) throw new RuntimeException('PDO connection unavailable');
    $query = $conn->prepare('SELECT id, student_name FROM students WHERE id = ?');
    $query->execute([$id]);
    $student = $query->fetch(PDO::FETCH_ASSOC);
    if (!$student) {
        header('Location: /student/login.php', true, 303);
        exit;
    }
    $profile = json_encode(['id' => (string)$student['id'], 'name' => (string)$student['student_name']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    error_log('PJMC universe bridge: '.$error->getMessage());
    http_response_code(503);
    echo 'PJMC game login is temporarily unavailable. Please return to the dashboard and try again.';
    exit;
}
?>
<!doctype html>
<html lang="hi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title>PJMC Explore Universe</title>
<style>
html,body{margin:0;width:100%;height:100%;overflow:hidden;background:#060e20;color:#dffaff;font:14px system-ui}
#game{width:100%;height:100%;border:0;display:block}
#notice{position:fixed;inset:0;display:grid;place-content:center;text-align:center;background:#060e20;gap:16px;padding:24px}
#notice[hidden]{display:none}a{color:#66dfff}
*{box-sizing:border-box}button{font:inherit}button:focus-visible{outline:2px solid #d9bb7f;outline-offset:4px}
#ranking-button{position:fixed;right:16px;top:52px;z-index:3;display:flex;align-items:center;gap:9px;padding:11px 16px;border:1px solid #ffffff24;border-radius:8px;background:#15191eea;color:#eeeae1;cursor:pointer;font:500 13px system-ui;box-shadow:0 4px 18px #0003}
#ranking-button svg{color:#d9bb7f;width:17px;height:17px}
#ranking{position:fixed;inset:0;z-index:4;background:#080b11b8;backdrop-filter:blur(12px);display:grid;place-items:center;padding:24px}#ranking[hidden]{display:none}
.ranking-card{width:min(640px,100%);max-height:calc(100dvh - 48px);overflow:auto;background:#171b21;color:#ebece9;border:1px solid #ffffff16;border-radius:18px;box-shadow:0 32px 100px #0009;font:14px/1.5 system-ui,-apple-system,'Segoe UI',sans-serif;scrollbar-width:thin;scrollbar-color:#41454b transparent}
.ranking-header{display:flex;justify-content:space-between;align-items:flex-start;padding:28px 30px 22px;gap:16px}.eyebrow{font-size:10px;font-weight:650;letter-spacing:.19em;color:#c5ad81;margin-bottom:7px}.ranking-card h2{font-size:29px;line-height:1.2;letter-spacing:-1px;font-weight:600;margin:0}.subtitle{color:#8f969f;font-size:13px;margin:9px 0 0}
.icon-button{display:grid;place-items:center;width:34px;height:34px;border:1px solid #ffffff14;border-radius:50%;background:transparent;color:#9ca2aa;cursor:pointer;flex-shrink:0}.icon-button:hover{background:#ffffff09;color:#fff}
.personal{margin:0 30px 25px;padding:19px 20px;background:#20252c;border:1px solid #ffffff0a;border-radius:11px}.personal-top{display:flex;align-items:center;justify-content:space-between;gap:12px}.personal-label{color:#939aa4;font-size:10px;letter-spacing:.12em;font-weight:600}.personal-name{margin:3px 0 0;font-size:15px;font-weight:550;overflow-wrap:anywhere}.personal-rank{font-size:25px;letter-spacing:-1px;color:#dfc18a;white-space:nowrap}.personal-rank small{color:#939aa4;font-size:10px;letter-spacing:.08em;margin-right:8px}
.personal-bottom{display:flex;justify-content:space-between;color:#9da4ac;font-size:12px;margin-top:17px}.personal-bottom strong{color:#e5e6e3;font-weight:550}.progress-track{height:3px;margin-top:10px;display:flex;gap:5px}.progress-track i{flex:1;background:#ffffff0e;border-radius:2px}.progress-track i.done{background:#cdb17d}
.list-heading{padding:0 30px 9px;display:flex;justify-content:space-between;align-items:center;font-size:12px;color:#a7adb4}.list-heading strong{color:#d7d9dc;font-weight:550}.list-heading span{font-size:11px;color:#737c86}
table{border-collapse:collapse;width:100%;table-layout:fixed}th{font-size:10px;letter-spacing:.09em;text-transform:uppercase;color:#777f8a;font-weight:500;text-align:left;padding:10px 12px;border-bottom:1px solid #ffffff0a}th:first-child,td:first-child{width:76px;padding-left:30px}th:last-child,td:last-child{width:100px;text-align:right;padding-right:30px}td{padding:15px 12px;border-bottom:1px solid #ffffff06;font-size:13px}tr.me{background:#cdb17d09}tr.me td:first-child{box-shadow:inset 2px 0 #cdb17d}.rank-number{display:inline-grid;place-items:center;width:27px;height:27px;border-radius:7px;font-size:12px;color:#9ca4ae;font-variant-numeric:tabular-nums}.rank-number.top{background:#cdb17d12;border:1px solid #cdb17d25;color:#dfc18a}.student-cell{display:flex;gap:11px;align-items:center;min-width:0}.avatar{width:31px;height:31px;display:grid;place-items:center;flex-shrink:0;background:#2b313a;border:1px solid #ffffff0a;color:#afb8c4;border-radius:50%;font-size:10px;font-weight:600}.student-name{overflow-wrap:anywhere;color:#dedfdf}.you{font-size:9px;color:#c9b589;border:1px solid #c9b58930;border-radius:4px;padding:1px 5px;margin-left:8px;white-space:nowrap}.score{font-weight:600;font-variant-numeric:tabular-nums;font-size:15px}.score span{color:#cdb17d;font-size:11px;margin-left:4px}
.ranking-footer{padding:17px 30px 24px}.footer-meta{display:flex;align-items:center;justify-content:space-between;gap:12px;color:#747d88;font-size:11px;margin-bottom:18px}#ranking-status{margin:0;color:#85968a;font-size:11px}#ranking-status.error{color:#e1a18b}.footer-actions{display:flex;gap:12px;align-items:center;justify-content:space-between}.refresh-button{display:flex;align-items:center;gap:7px;border:0;padding:10px 0;background:transparent;color:#a4abb3;font-size:12px;cursor:pointer}.refresh-button:hover{color:#eee}.return-button{background:#e2d0aa;color:#24211c;font-weight:600;font-size:12px;border:0;border-radius:7px;padding:12px 18px;cursor:pointer}.return-button:hover{background:#ecdabb}.empty-row{text-align:center!important;padding:32px!important;color:#929ba6}.pause-note{margin:13px 0 0;font-size:10px;text-align:right;color:#747c85}
@media(max-width:520px){#ranking{padding:12px}.ranking-card{max-height:calc(100dvh - 24px);border-radius:14px}.ranking-header{padding:23px 20px 20px}.ranking-card h2{font-size:25px}.personal{margin:0 20px 22px;padding:16px}.list-heading{padding-left:20px;padding-right:20px}th:first-child,td:first-child{width:54px;padding-left:18px}th:last-child,td:last-child{width:72px;padding-right:18px}td{padding:13px 8px}.student-cell{gap:8px}.avatar{width:26px;height:26px}.student-name{font-size:12px}.you{margin-left:4px}.ranking-footer{padding:17px 20px 20px}.footer-meta{align-items:flex-start;flex-direction:column;gap:5px}.personal-rank{font-size:23px}#ranking-button{right:10px;padding:9px 12px}}
@media(max-width:760px){#ranking-button{top:10px;right:68px;height:44px;padding:8px 10px;font-size:11px;border-radius:10px;gap:6px}#ranking-button svg{width:14px;height:14px}}
/* Control Centre palette; the authenticated Explorer synchronises manual choices. */
:root { color-scheme:light dark; --surface:light-dark(#e8ecf1,#172030);
 --tile:light-dark(#f2f5f9,#222f44); --ink:light-dark(#3f444e,#e8ecf1);
 --dim:light-dark(#545f70,#afbdd0); --accent:light-dark(#355aaf,#aec4ff);
 --edge:light-dark(#c9d1de,#394760); --glint:light-dark(#fff,#ffffff20); }
:root[data-appearance="light"] {color-scheme:light}
:root[data-appearance="dark"] {color-scheme:dark}
#ranking-button,.ranking-card,#notice {background:var(--surface);color:var(--ink);border-color:var(--edge)}
#ranking-button,.ranking-card,.personal,.ranking-card button {box-shadow:inset 1px 1px 2px var(--glint),2px 4px 10px #17203030}
#ranking-button svg,.ranking-card .eyebrow,.ranking-card .personal-rank,.ranking-card .rank-number.top,#notice a {color:var(--accent)}
#ranking {background:#10162266;backdrop-filter:blur(8px)}
.ranking-card {border-radius:22px}
.ranking-card :is(.subtitle,.footer-meta,.personal-label,.list-heading span,.personal-bottom,.list-heading,th,td,.rank-number,.star-count,#ranking-status) {color:var(--dim)}
.ranking-card :is(.personal,.avatar,button,.rank-number.top) {background:var(--tile);color:var(--ink);border-color:var(--edge)}
.ranking-card :is(.personal-name,.student-name,strong,.student-cell,.stars) {color:var(--ink)}
.ranking-card tr.me {background:var(--tile)}
.ranking-card .return-button {color:var(--accent);border:1px solid #5a7fe0}
.ranking-card .progress-track i {background:var(--edge)}
.ranking-card .progress-track i.done {background:#5a7fe0}
@media(max-width:760px){#ranking-button{top:74px;right:12px;height:38px}}
#ranking-button[hidden]{display:none}
</style>
</head>
<body>
<div id="notice"><span id="status">PJMC गेम खुल रहा है…</span><a href="dashboard.php">Dashboard पर वापस जाएँ</a></div>
<iframe id="game" title="PJMC Solar System Explorer" allow="fullscreen; autoplay; gamepad" allowfullscreen referrerpolicy="no-referrer"></iframe>
<button id="ranking-button" type="button"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M8 3h8v7a4 4 0 0 1-8 0V3Z M8 5H4v3a4 4 0 0 0 4 4m8-7h4v3a4 4 0 0 1-4 4M12 14v5m-4 2h8m-6-2h4"/></svg>Leaderboard</button>
<section id="ranking" hidden role="dialog" aria-modal="true" aria-labelledby="ranking-title">
<div class="ranking-card">
<header class="ranking-header"><div><div class="eyebrow">PJMC · SPACE EXPLORERS</div><h2 id="ranking-title">Leaderboard</h2><p class="subtitle">हर मिशन के साथ, एक कदम आगे।</p></div><button class="icon-button" id="ranking-dismiss" aria-label="Close leaderboard" type="button"><svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true"><path d="m5 5 10 10M15 5 5 15"/></svg></button></header>
<div class="personal" id="ranking-me"><div class="personal-top"><div><div class="personal-label">YOUR PROGRESS</div><div class="personal-name" id="personal-name"></div></div><div class="personal-rank"><small>RANK</small><span id="personal-rank">—</span></div></div><div class="personal-bottom"><span><strong id="personal-stars">—</strong> / <span id="personal-max-stars">30</span> stars</span><span id="personal-missions">— / 10 missions</span></div><div class="progress-track" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i></div></div>
<div class="list-heading"><strong>Student rankings</strong><span>TOP 50</span></div>
<table aria-label="Student leaderboard"><thead><tr><th>Rank</th><th>Explorer</th><th>Stars</th></tr></thead><tbody id="ranking-rows"></tbody></table>
<footer class="ranking-footer"><div class="footer-meta"><p id="ranking-status" role="status">Records लोड हो रहे हैं…</p><span>समान stars, समान rank</span></div><div class="footer-actions"><button id="ranking-refresh" class="refresh-button" type="button"><svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M16 8a6 6 0 1 0 0 5M16 3v5h-5"/></svg>Refresh</button><button id="ranking-close" class="return-button" type="button">गेम में वापस <span aria-hidden="true">↗</span></button></div><p class="pause-note">Ranking खुलने पर flight अपने आप pause होगी। वापस जाकर Resume दबाएँ।</p></footer>
</div></section>
<script>
(() => {
    const game = document.getElementById('game');
    const profile = <?= $profile ?>;
    const origin = 'https://xivam-jha.github.io';
    const csrf = <?= json_encode($csrf, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const panel = document.getElementById('ranking');
    const status = document.getElementById('ranking-status');
    let lastRefresh = 0;
    let frameNonce = null;
    window.addEventListener('message', event => {
        if (event.origin !== origin || event.source !== game.contentWindow || !frameNonce ||
            event.data?.nonce !== frameNonce || event.data.type !== 'pjmc:appearance') return;
        if (['light','dark'].includes(event.data.appearance)) document.documentElement.dataset.appearance = event.data.appearance;
    });
    const notifyRanking = open => {
        if (frameNonce) game.contentWindow.postMessage({type:'pjmc:overlay-state', reason:'ranking', open, nonce:frameNonce}, origin);
    };
    document.getElementById('personal-name').textContent = profile.name;
    function renderRecords(result) {
        const tbody = document.getElementById('ranking-rows'); tbody.replaceChildren();
        for (const entry of result.entries || []) {
            const row = document.createElement('tr'); if (entry.isMe) row.className = 'me';
            const rank = document.createElement('td');
            const rankBadge = document.createElement('span'); rankBadge.className='rank-number' + (entry.rank <= 3 ? ' top' : ''); rankBadge.textContent=entry.rank; rank.append(rankBadge);
            const student = document.createElement('td'); const person=document.createElement('div'); person.className='student-cell';
            const avatar=document.createElement('span'); avatar.className='avatar'; avatar.setAttribute('aria-hidden','true'); avatar.textContent=String(entry.name).trim().split(/\s+/).slice(0,2).map(part=>Array.from(part)[0] || '').join('').toUpperCase();
            const name=document.createElement('span'); name.className='student-name'; name.textContent=entry.name;
            if (entry.isMe) { const you=document.createElement('span'); you.className='you'; you.textContent='YOU'; name.append(you); }
            person.append(avatar,name); student.append(person);
            const score=document.createElement('td'); score.className='score'; score.textContent=entry.stars;
            const star=document.createElement('span'); star.textContent='★'; score.append(star);
            row.append(rank,student,score); tbody.append(row);
        }
        if (!result.entries.length) { const row=document.createElement('tr'); const cell=document.createElement('td');cell.colSpan=3;cell.className='empty-row';cell.textContent='पहला mission पूरा करें। आपकी यात्रा यहीं से शुरू होती है।';row.append(cell);tbody.append(row); }
        document.getElementById('personal-rank').textContent = result.me.rank ? String(result.me.rank).padStart(2,'0') : '—';
        document.getElementById('personal-stars').textContent = result.me.stars;
        const total = Number.isInteger(result.totalMissions) && result.totalMissions > 0 && result.totalMissions <= 100 ? result.totalMissions : 4;
        document.getElementById('personal-max-stars').textContent = total * 3;
        document.getElementById('personal-missions').textContent = result.me.missions + ' / ' + total + ' missions';
        const track = document.querySelector('.progress-track');
        track.replaceChildren();
        for (let index = 0; index < total; index++) {
            const segment = document.createElement('i');
            segment.classList.toggle('done', index < result.me.missions); track.append(segment);
        }
        status.className = '';
        status.textContent = 'Updated just now';
    }
    async function records(action, payload = {}) {
        try {
            const response = await fetch('universe-records.php', {
                method:'POST', credentials:'same-origin', cache:'no-store',
                headers:{'Content-Type':'application/json'}, signal:AbortSignal.timeout(9000),
                body:JSON.stringify({action, csrf, account:profile.id, mission:payload.mission, answer:payload.answer})
            });
            if (!response.headers.get('content-type')?.includes('application/json')) throw new Error('Online record नहीं मिला। Dashboard से फिर खोलें।');
            const result = await response.json();
            if (!response.ok) throw new Error(result.error || 'Online record save नहीं हुआ।');
            renderRecords(result); return result;
        } catch (error) {
            status.className = 'error';
            status.textContent = error.name === 'TimeoutError' || error instanceof TypeError ? 'Internet / server उपलब्ध नहीं है। Refresh दबाकर फिर कोशिश करें।' : error.message;
            throw new Error(status.textContent);
        }
    }
    const refresh = () => { if (Date.now()-lastRefresh < 1000) return; lastRefresh=Date.now(); status.textContent='Records लोड हो रहे हैं…'; records('load').catch(()=>{}); };
    document.getElementById('ranking-button').onclick = () => { panel.hidden=false; game.inert=true; notifyRanking(true); document.getElementById('ranking-close').focus(); refresh(); };
    document.getElementById('ranking-refresh').onclick = refresh;
    const close = () => { panel.hidden=true; game.inert=false; notifyRanking(false); document.getElementById('ranking-button').focus(); };
    document.getElementById('ranking-close').onclick = close;
    document.getElementById('ranking-dismiss').onclick = close;
    panel.addEventListener('click', event => { if (event.target === panel) close(); });
    panel.addEventListener('keydown', event => {
        if (event.key !== 'Tab') return;
        const buttons = [...panel.querySelectorAll('button')];
        if (event.shiftKey && document.activeElement === buttons[0]) { event.preventDefault(); buttons.at(-1).focus(); }
        else if (!event.shiftKey && document.activeElement === buttons.at(-1)) { event.preventDefault(); buttons[0].focus(); }
    });
    document.addEventListener('keydown', event => { if (event.key==='Escape' && !panel.hidden) close(); });
    // PJMC SPACE BACK BRIDGE — Android -> PHP -> authenticated iframe.
    // No history navigation, reload or record changes are performed here.
    let backRequest = null;
    const validBackId = value => typeof value === 'string' && /^[A-Za-z0-9_-]{1,80}$/.test(value);

    function finishBack(request, result) {
        if (backRequest !== request || request.result !== 'pending') return;
        clearTimeout(request.timer);
        request.result = result;
    }

    function requestBack(id) {
        if (!validBackId(id)) return 'unavailable';
        if (backRequest?.id === id) return getBackStatus(id);
        if (backRequest?.result === 'pending') return 'busy';

        const request = {id, nonce: frameNonce, result: 'pending', timer: null,
                         expiresAt: Date.now() + 800};
        backRequest = request;

        // The outer Leaderboard has priority over inner game screens.
        if (!panel.hidden) {
            close();
            finishBack(request, 'handled');
            return request.result;
        }
        if (!frameNonce || !game.contentWindow) {
            finishBack(request, 'unavailable');
            return request.result;
        }
        request.timer = setTimeout(() => finishBack(request, 'unavailable'), 800);
        try {
            game.contentWindow.postMessage({
                type: 'pjmc:back-request', nonce: request.nonce,
                requestId: id, expiresAt: request.expiresAt
            }, origin);
        } catch (_) {
            finishBack(request, 'unavailable');
        }
        return request.result;
    }

    function getBackStatus(id) {
        if (!validBackId(id) || backRequest?.id !== id) return 'unavailable';
        if (backRequest.result === 'pending' && Date.now() >= backRequest.expiresAt) {
            finishBack(backRequest, 'unavailable');
        }
        return backRequest.result;
    }

    function cancelBack(id) {
        if (validBackId(id) && backRequest?.id === id) {
            finishBack(backRequest, 'unavailable');
        }
    }

    window.PJMCSpaceBack = Object.freeze({request: requestBack, status: getBackStatus, cancel: cancelBack});

    window.addEventListener('message', event => {
        const data = event.data;
        const request = backRequest;
        if (event.origin !== origin || event.source !== game.contentWindow ||
            !frameNonce || !request || request.result !== 'pending' ||
            data?.type !== 'pjmc:back-result' || data.nonce !== frameNonce ||
            data.nonce !== request.nonce || data.requestId !== request.id ||
            typeof data.handled !== 'boolean') return;
        if (Date.now() >= request.expiresAt) {
            finishBack(request, 'unavailable');
            return;
        }
        finishBack(request, data.handled ? 'handled' : 'unhandled');
    });

    // A small queue preserves mission ordering and bounds concurrent requests.
    let requests = Promise.resolve(), queued = 0;
    window.addEventListener('message', event => {
        if (event.origin !== origin || event.source !== game.contentWindow || event.data?.type !== 'pjmc:records' ||
            !/^[A-Za-z0-9_-]{43}$/.test(event.data.nonce || '') || !['load','award'].includes(event.data.action)) return;
        const data = event.data;
        const reply = payload => game.contentWindow.postMessage({type:'pjmc:records-result',nonce:data.nonce,...payload},origin);
        if (queued >= 4) { reply({error:'कुछ सेकंड बाद फिर कोशिश करें।'}); return; }
        queued++;
        requests = requests.then(async () => {
            try { reply({result:await records(data.action, data)}); }
            catch (error) { reply({error:error.message}); }
            finally { queued--; }
        });
    });
    const expires = Date.now() + 3600000;
    const timer = setTimeout(() => {
        document.getElementById('status').textContent = 'गेम नहीं खुल पाया। Internet जाँचकर पेज refresh करें।';
    }, 25000);
    window.addEventListener('message', event => {
        if (event.origin !== origin || event.source !== game.contentWindow ||
            event.data?.type !== 'pjmc:ready' || typeof event.data.nonce !== 'string' ||
            !/^[A-Za-z0-9_-]{43}$/.test(event.data.nonce)) return;
        if (Date.now() >= expires) { location.reload(); return; }
        if (backRequest?.result === 'pending' && frameNonce !== event.data.nonce) {
            finishBack(backRequest, 'unavailable');
        }
        frameNonce = event.data.nonce;
        game.contentWindow.postMessage({ type: 'pjmc:student', nonce: event.data.nonce, student: profile }, origin);
        clearTimeout(timer);
        document.getElementById('notice').hidden = true;
    });
    window.addEventListener('message', event => {
        if (event.origin !== origin || event.source !== game.contentWindow || event.data?.type !== 'pjmc:overlay' || typeof event.data.open !== 'boolean') return;
        document.getElementById('ranking-button').hidden = event.data.open;
    });
    window.addEventListener('message', event => {
        if (event.origin !== origin || event.source !== game.contentWindow || event.data?.type !== 'pjmc:flight-ready' ||
            !frameNonce || event.data.nonce !== frameNonce) return;
        notifyRanking(!panel.hidden);
    });
    // Install the listener before the child starts loading to avoid a race.
    game.src = origin + '/pjmc_solar_system/#pjmc=bridge';
    window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
})();
</script>
</body>
</html>
