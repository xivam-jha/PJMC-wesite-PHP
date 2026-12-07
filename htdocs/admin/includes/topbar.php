<?php
/* =========================================================
   PJMC ERP | Premium Compact 3D Glass Topbar
   File: /admin/includes/topbar.php
   No new SQL, libraries or external clock API required.
========================================================= */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$adminName = (string) ($_SESSION['admin_name'] ?? 'Administrator');
date_default_timezone_set('Asia/Kolkata');
$pjmcHeaderEscape = static function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$pjmcHeaderPhotoPath = dirname(__DIR__) . '/profilephoto/profilephoto.jpg';
$pjmcHeaderPhotoUrl = '';
if (is_file($pjmcHeaderPhotoPath) && is_readable($pjmcHeaderPhotoPath)) {
    $pjmcHeaderPhotoUrl = '/admin/profilephoto/profilephoto.jpg?v=' . (int) filemtime($pjmcHeaderPhotoPath);
}
$pjmcHeaderNow = time();
$pjmcHeaderTime = explode(':', date('h:i:s', $pjmcHeaderNow));
?>

<style>
/* Scoped styles: do not change the existing Bootstrap navbar globally. */
#pjmcTopbarSlot {
    --pjmc-header-height: 116px;
    min-width: 0;
    position: relative;
    margin-bottom: 12px;
}
#pjmcTopbarSlot.pjmc-header-fixed {
    height: var(--pjmc-header-height);
}
#pjmcTopbar {
    --header-ink: #253653;
    --header-blue: #3267ce;
    --header-muted: #526783;
    box-sizing: border-box;
    width: 100%;
    min-width: 0;
    color: var(--header-ink);
    padding: 9px 12px;
    border: 1px solid rgba(255,255,255,.94);
    border-radius: 20px;
    background: linear-gradient(145deg, rgba(255,255,255,.97), rgba(231,239,249,.96));
    box-shadow: 0 8px 24px rgba(93,117,156,.18), inset 0 1px 2px #fff, inset 0 -1px 2px rgba(151,174,208,.18);
    -webkit-backdrop-filter: blur(18px);
    backdrop-filter: blur(18px);
    z-index: 1040;
}
#pjmcTopbarSlot.pjmc-header-fixed #pjmcTopbar {
    position: fixed;
    top: max(7px, env(safe-area-inset-top, 0px));
    left: var(--pjmc-header-left, 0px);
    width: var(--pjmc-header-width, 100%);
}
#pjmcTopbar *, #pjmcTopbar *::before, #pjmcTopbar *::after {
    box-sizing: border-box;
}
#pjmcTopbar .pjmc-header-main {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 0;
}
#pjmcTopbar .pjmc-header-brand {
    display: flex;
    flex-direction: column;
    flex: 1;
    min-width: 0;
    text-decoration: none;
    color: var(--header-ink);
    line-height: 1.2;
}
#pjmcTopbar .pjmc-header-brand strong {
    font-size: 19px;
    font-weight: 800;
    letter-spacing: -.35px;
}
#pjmcTopbar .pjmc-header-brand small {
    color: var(--header-muted);
    font-size: 11px;
    margin-top: 3px;
    overflow-wrap: anywhere;
}
#pjmcTopbar .pjmc-header-button {
    position: relative;
    display: inline-flex;
    flex: 0 0 40px;
    width: 40px;
    height: 40px;
    align-items: center;
    justify-content: center;
    border: 1px solid #fff;
    border-radius: 13px;
    background: linear-gradient(145deg, #fff, #dfe9f8);
    color: var(--header-blue);
    font-size: 17px;
    text-decoration: none;
    cursor: pointer;
    box-shadow: 3px 4px 8px #a9bbd14a, -2px -2px 6px #ffffffc9, inset 0 1px 1px #fff;
    transition: transform .18s ease, box-shadow .18s ease;
    -webkit-tap-highlight-color: transparent;
}
#pjmcTopbar .pjmc-header-button:active,
#pjmcTopbar .pjmc-header-profile:active {
    transform: scale(.94);
}
#pjmcTopbar :is(button,a):focus-visible {
    outline: 2px solid #3267ce;
    outline-offset: 3px;
}
#pjmcTopbar .pjmc-header-button[hidden], #pjmcTopbar [hidden] {
    display: none !important;
}
#pjmcTopbar .pjmc-header-profile-wrap {
    position: relative;
    flex: 0 0 auto;
}
#pjmcTopbar .pjmc-header-profile {
    position: relative;
    width: 43px;
    height: 43px;
    border: 0;
    border-radius: 50%;
    padding: 3px;
    background: #fff;
    cursor: pointer;
    box-shadow: 0 4px 10px #8fa7cd55;
    display: grid;
    place-items: center;
    transition: transform .18s ease;
    isolation: isolate;
    overflow: hidden;
}
#pjmcTopbar .pjmc-header-profile::before {
    content: '';
    position: absolute;
    inset: -2px;
    border-radius: 50%;
    background: conic-gradient(#62b5ed,#8c91ed,#ed8bc0,#ffc871,#62b5ed);
    animation: pjmcTopbarRing 9s linear infinite;
    z-index: -1;
}
@keyframes pjmcTopbarRing { to { transform: rotate(360deg); } }
#pjmcTopbar .pjmc-header-avatar {
    position: relative;
    width: 100%;
    height: 100%;
    display: grid;
    place-items: center;
    overflow: hidden;
    border: 2px solid #fff;
    border-radius: 50%;
    background: #e3ebf9;
    color: var(--header-blue);
    font-size: 16px;
}
#pjmcTopbar .pjmc-header-avatar img {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    border-radius: 50%;
    object-fit: cover;
}
#pjmcTopbar .pjmc-header-meta {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-top: 8px;
    padding: 7px 2px 0;
    border-top: 1px solid #cfdaeb;
    min-width: 0;
}
#pjmcTopbar .pjmc-header-date {
    display: flex;
    align-items: center;
    gap: 7px;
    min-width: 0;
    line-height: 1.3;
}
#pjmcTopbar .pjmc-header-date > i {
    color: var(--header-blue);
    font-size: 16px;
}
#pjmcTopbar .pjmc-header-date span {
    display: block;
    font-size: 10px;
    color: var(--header-muted);
}
#pjmcTopbar .pjmc-header-date strong {
    display: block;
    font-size: 12px;
    white-space: nowrap;
    font-weight: 750;
}
#pjmcTopbar .pjmc-header-clock {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 3px;
    flex-shrink: 0;
    color: #2454a4;
    font-variant-numeric: tabular-nums;
}
#pjmcTopbar .pjmc-flip-unit {
    position: relative;
    width: 34px;
    height: 34px;
    perspective: 200px;
    border-radius: 8px;
    background: #e3ebf8;
    box-shadow: 2px 3px 5px #91a6c64d, -2px -2px 5px #fff;
    font-family: ui-monospace, 'Courier New', monospace;
    font-size: 21px;
    font-weight: 750;
    line-height: 34px;
    text-align: center;
}
#pjmcTopbar .pjmc-flip-half {
    position: absolute;
    inset-inline: 0;
    height: 50%;
    overflow: hidden;
    border: 1px solid #fff;
    backface-visibility: hidden;
    -webkit-backface-visibility: hidden;
}
#pjmcTopbar .pjmc-flip-half b {
    position: absolute;
    inset-inline: 0;
    height: 34px;
    line-height: 34px;
    font: inherit;
    line-height: 34px;
}
#pjmcTopbar .pjmc-flip-top {
    top: 0;
    background: linear-gradient(#fff,#e6edf9);
    border-radius: 8px 8px 1px 1px;
    border-bottom-color: #b0c1dc;
    transform-origin: center bottom;
}
#pjmcTopbar .pjmc-flip-top b { top: -1px; }
#pjmcTopbar .pjmc-flip-bottom {
    bottom: 0;
    background: linear-gradient(#d1dff1,#f4f8ff);
    border-radius: 1px 1px 8px 8px;
    border-top-color: #b0c1dc;
    transform-origin: center top;
}
#pjmcTopbar .pjmc-flip-bottom b { bottom: -1px; }
#pjmcTopbar .pjmc-flip-leaf { z-index: 2; pointer-events: none; }
#pjmcTopbar .pjmc-flip-leaf.pjmc-flip-out {
    animation: pjmcTopbarFlipOut .22s ease-in forwards;
}
#pjmcTopbar .pjmc-flip-leaf.pjmc-flip-in {
    animation: pjmcTopbarFlipIn .23s .22s ease-out both;
}
@keyframes pjmcTopbarFlipOut { from {transform:rotateX(0deg);} to {transform:rotateX(-90deg);} }
@keyframes pjmcTopbarFlipIn { from {transform:rotateX(90deg);} to {transform:rotateX(0deg);} }
#pjmcTopbar .pjmc-clock-colon {
    font-weight: 800;
    font-size: 17px;
    animation: pjmcTopbarBlink 1s steps(1,end) infinite;
}
@keyframes pjmcTopbarBlink { 50% {opacity:.45;} }
#pjmcTopbar .pjmc-clock-zone {
    display: flex;
    flex-direction: column;
    gap: 2px;
    font-size: 9px;
    font-weight: 750;
    line-height: 1.1;
    margin-left: 3px;
}
#pjmcTopbar .pjmc-clock-zone small { font-size: 9px; color: var(--header-muted); }
#pjmcTopbar .pjmc-header-dropdown {
    position: absolute;
    right: 0;
    top: calc(100% + 10px);
    width: min(240px, calc(100vw - 32px));
    padding: 8px;
    border: 1px solid #fff;
    border-radius: 17px;
    background: #f5f8fe;
    box-shadow: 0 15px 35px #627fa33d, inset 0 1px 1px #fff;
    animation: pjmcTopbarDropdown .18s ease-out both;
    z-index: 2;
}
@keyframes pjmcTopbarDropdown { from {opacity:0;transform:translateY(-5px) scale(.98);} to {opacity:1;transform:none;} }
#pjmcTopbar .pjmc-header-account {
    padding: 8px 10px;
    border-bottom: 1px solid #dce5f2;
    margin-bottom: 5px;
    overflow-wrap: anywhere;
}
#pjmcTopbar .pjmc-header-account strong { display:block; font-size: 14px; }
#pjmcTopbar .pjmc-header-account small { color:var(--header-muted); font-size:11px; }
#pjmcTopbar .pjmc-header-dropdown a {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 11px 10px;
    border-radius: 10px;
    text-decoration: none;
    color: var(--header-ink);
    font-size: 13px;
    font-weight: 600;
}
#pjmcTopbar .pjmc-header-dropdown a:hover { background:#e5edfa; }
#pjmcTopbar .pjmc-header-dropdown a i { width:18px; text-align:center; color:var(--header-blue); }
#pjmcTopbar .pjmc-header-dropdown a.pjmc-header-logout,
#pjmcTopbar .pjmc-header-dropdown a.pjmc-header-logout i { color:#b4233b; }
/* Hide only the original floating menu trigger after the new trigger is wired. */
body.pjmc-topbar-connected #mobileMenuBtn { display:none !important; }
@media (min-width: 900px) {
    #pjmcTopbar { display:flex; align-items:center; gap:16px; padding:10px 15px; }
    #pjmcTopbar .pjmc-header-main { flex:1; }
    #pjmcTopbar .pjmc-header-meta { margin:0; padding:0 0 0 15px; border-top:0; border-left:1px solid #cfdaeb; gap:14px; }
}
@media (max-width: 768px) {
    /* The earlier dashboard reserved 65px for the floating menu. Remove that reservation only after integration. */
    body.pjmc-topbar-connected .main-content { padding-top: max(8px, env(safe-area-inset-top,0px)) !important; }
    #pjmcTopbar { padding:8px 10px; border-radius:17px; }
    #pjmcTopbar .pjmc-header-main { gap:8px; }
    #pjmcTopbar .pjmc-header-brand strong { font-size:17px; }
    #pjmcTopbar .pjmc-header-brand small { font-size:10px; }
    #pjmcTopbar .pjmc-header-button { flex-basis:36px; width:36px; height:36px; font-size:15px; border-radius:11px; }
    #pjmcTopbar .pjmc-header-profile { width:39px; height:39px; }
}
@media (max-width: 350px) {
    #pjmcTopbar .pjmc-header-date > i { display:none; }
    #pjmcTopbar .pjmc-header-date strong { font-size:11px; }
    #pjmcTopbar .pjmc-header-main { gap:5px; }
    #pjmcTopbar .pjmc-header-brand small { font-size:9px; }
    #pjmcTopbar .pjmc-flip-unit { width:30px; font-size:19px; }
}
@media (prefers-reduced-motion: reduce) {
    #pjmcTopbar *, #pjmcTopbar *::before { animation:none !important; transition:none !important; }
}
</style>

<div id="pjmcTopbarSlot">
    <header id="pjmcTopbar" aria-label="PJMC admin topbar">
        <div class="pjmc-header-main">
            <button type="button" class="pjmc-header-button" id="pjmcTopbarMenu" aria-controls="adminSidebar" aria-expanded="false" aria-label="Open menu" hidden>
                <i class="fa-solid fa-bars" aria-hidden="true"></i>
            </button>
            <a class="pjmc-header-brand" href="/admin/dashboard.php">
                <strong>Admin Control Pannel</strong>
                <small>Pawan Jha Mathematics Classes</small>
            </a>
            <a class="pjmc-header-button" href="/admin/notifications/index.php" aria-label="Notifications" title="Notifications">
                <i class="fa-solid fa-bell" aria-hidden="true"></i>
            </a>
            <div class="pjmc-header-profile-wrap" id="pjmcTopbarProfileWrap">
                <button type="button" id="pjmcTopbarProfile" class="pjmc-header-profile" aria-label="Admin account options" aria-controls="pjmcTopbarDropdown" aria-expanded="false" title="<?= $pjmcHeaderEscape($adminName) ?>">
                    <span class="pjmc-header-avatar">
                        <i class="fa-solid fa-user-shield" aria-hidden="true"></i>
                        <?php if ($pjmcHeaderPhotoUrl !== ''): ?>
                            <img id="pjmcTopbarPhoto" src="<?= $pjmcHeaderEscape($pjmcHeaderPhotoUrl) ?>" alt="">
                        <?php endif; ?>
                    </span>
                </button>
                <div class="pjmc-header-dropdown" id="pjmcTopbarDropdown" hidden>
                    <div class="pjmc-header-account">
                        <strong><?= $pjmcHeaderEscape($adminName) ?></strong>
                        <small>Administrator</small>
                    </div>
                    <a href="/admin/account/index.php"><i class="fa-solid fa-user-shield" aria-hidden="true"></i> Admin Account</a>
                    <a href="/admin/settings/index.php"><i class="fa-solid fa-gear" aria-hidden="true"></i> Settings</a>
                    <a href="/admin/logout.php" class="pjmc-header-logout"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i> Logout</a>
                </div>
            </div>
        </div>
        <div class="pjmc-header-meta">
            <div class="pjmc-header-date">
                <i class="fa-solid fa-calendar-days" aria-hidden="true"></i>
                <div>
                    <span id="pjmcTopbarDay"><?= $pjmcHeaderEscape(date('l', $pjmcHeaderNow)) ?></span>
                    <strong id="pjmcTopbarDate"><?= $pjmcHeaderEscape(date('d M Y', $pjmcHeaderNow)) ?></strong>
                </div>
            </div>
            <div class="pjmc-header-clock" id="liveClock" role="timer" aria-live="off" aria-label="<?= $pjmcHeaderEscape(date('h:i:s A', $pjmcHeaderNow)) ?> IST" data-server-ms="<?= $pjmcHeaderNow * 1000 ?>">
                <?php foreach ($pjmcHeaderTime as $pjmcHeaderIndex => $pjmcHeaderPair): ?>
                    <?php if ($pjmcHeaderIndex > 0): ?><span class="pjmc-clock-colon" aria-hidden="true">:</span><?php endif; ?>
                    <span class="pjmc-flip-unit" data-value="<?= $pjmcHeaderEscape($pjmcHeaderPair) ?>" aria-hidden="true">
                        <span class="pjmc-flip-half pjmc-flip-top"><b><?= $pjmcHeaderEscape($pjmcHeaderPair) ?></b></span>
                        <span class="pjmc-flip-half pjmc-flip-bottom"><b><?= $pjmcHeaderEscape($pjmcHeaderPair) ?></b></span>
                    </span>
                <?php endforeach; ?>
                <span class="pjmc-clock-zone" aria-hidden="true"><span id="pjmcTopbarPeriod"><?= $pjmcHeaderEscape(date('A', $pjmcHeaderNow)) ?></span><small>IST</small></span>
            </div>
        </div>
    </header>
</div>

<script>
(function () {
    'use strict';
    const slot = document.getElementById('pjmcTopbarSlot');
    const header = document.getElementById('pjmcTopbar');
    const clock = document.getElementById('liveClock');
    if (!slot || !header || !clock || slot.dataset.ready) return;
    slot.dataset.ready = '1';

    /* True fixed positioning with a measured spacer to prevent content overlap. */
    let queued = false;
    function alignHeader() {
        const rect = slot.getBoundingClientRect();
        if (rect.width <= 0) return;
        slot.style.setProperty('--pjmc-header-left', rect.left + 'px');
        slot.style.setProperty('--pjmc-header-width', rect.width + 'px');
        slot.style.setProperty('--pjmc-header-height', (Math.ceil(header.getBoundingClientRect().height) + 8) + 'px');
        slot.classList.add('pjmc-header-fixed');
    }
    function requestAlign() {
        if (queued) return;
        queued = true;
        requestAnimationFrame(function () { queued = false; alignHeader(); });
    }
    window.addEventListener('resize', requestAlign, {passive:true});
    if (window.visualViewport) window.visualViewport.addEventListener('resize', requestAlign, {passive:true});
    if (window.ResizeObserver) {
        const observer = new ResizeObserver(requestAlign);
        observer.observe(slot);
        observer.observe(header);
    }
    if (window.MutationObserver) {
        new MutationObserver(requestAlign).observe(document.body, {attributes:true, attributeFilter:['class']});
    }
    alignHeader();
    requestAlign();

    /* Reuse the actual sidebar event handlers; never create a second drawer. */
    const menu = document.getElementById('pjmcTopbarMenu');
    const mobile = window.matchMedia('(max-width:768px)');
    function wireMenu() {
        const original = document.getElementById('mobileMenuBtn');
        const collapse = document.getElementById('pjmcSidebarCollapse');
        function refreshMenu() {
            const target = mobile.matches ? original : collapse;
            menu.hidden = !target;
            if (target) {
                menu.setAttribute('aria-expanded', target.getAttribute('aria-expanded') || 'false');
                menu.setAttribute('aria-label', target.getAttribute('aria-label') || 'Toggle menu');
            }
        }
        if (original) document.body.classList.add('pjmc-topbar-connected');
        menu.addEventListener('click', function () {
            const target = mobile.matches ? original : collapse;
            if (target) target.click();
            refreshMenu();
            requestAlign();
        });
        if (window.MutationObserver) {
            const menuObserver = new MutationObserver(refreshMenu);
            [original,collapse].forEach(function (target) {
                if (target) menuObserver.observe(target, {attributes:true,attributeFilter:['aria-expanded','aria-label']});
            });
        }
        if (mobile.addEventListener) mobile.addEventListener('change', refreshMenu);
        else if (mobile.addListener) mobile.addListener(refreshMenu);
        refreshMenu();
        requestAlign();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', wireMenu, {once:true});
    else wireMenu();

    /* Standalone profile dropdown. No duplicate Bootstrap handler. */
    const profile = document.getElementById('pjmcTopbarProfile');
    const dropdown = document.getElementById('pjmcTopbarDropdown');
    const wrap = document.getElementById('pjmcTopbarProfileWrap');
    function closeProfile(returnFocus) {
        dropdown.hidden = true;
        profile.setAttribute('aria-expanded','false');
        if (returnFocus) profile.focus();
    }
    profile.addEventListener('click', function () {
        dropdown.hidden = !dropdown.hidden;
        profile.setAttribute('aria-expanded', String(!dropdown.hidden));
    });
    document.addEventListener('click', function (event) {
        if (!dropdown.hidden && !wrap.contains(event.target)) closeProfile(false);
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !dropdown.hidden) closeProfile(true);
    });
    const photo = document.getElementById('pjmcTopbarPhoto');
    if (photo) {
        function hidePhoto() { photo.hidden = true; }
        photo.addEventListener('error', hidePhoto);
        if (photo.complete && !photo.naturalWidth) hidePhoto();
    }

    /* Server time at page render + elapsed time. No dependency on device timezone. */
    const baseTime = Number(clock.dataset.serverMs);
    const elapsedStart = performance.now();
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)');
    const units = Array.from(clock.querySelectorAll('.pjmc-flip-unit'));
    const formatter = new Intl.DateTimeFormat('en-GB', {
        timeZone:'Asia/Kolkata', weekday:'long', day:'2-digit', month:'short', year:'numeric',
        hour:'2-digit', minute:'2-digit', second:'2-digit', hour12:false
    });
    function flip(unit, value) {
        const old = unit.dataset.value;
        if (old === value) return;
        unit.querySelectorAll('.pjmc-flip-leaf').forEach(function (leaf) { leaf.remove(); });
        const top = unit.querySelector('.pjmc-flip-top');
        const bottom = unit.querySelector('.pjmc-flip-bottom');
        unit.dataset.value = value;
        top.firstElementChild.textContent = value;
        bottom.firstElementChild.textContent = value;
        if (reduce.matches || document.hidden) return;
        const outgoing = top.cloneNode(true);
        outgoing.firstElementChild.textContent = old;
        outgoing.classList.add('pjmc-flip-leaf','pjmc-flip-out');
        const incoming = bottom.cloneNode(true);
        incoming.classList.add('pjmc-flip-leaf','pjmc-flip-in');
        /* Keep the previous lower half visible until the incoming leaf begins. */
        bottom.firstElementChild.textContent = old;
        unit.append(outgoing,incoming);
        setTimeout(function () {
            if (unit.dataset.value === value) bottom.firstElementChild.textContent = value;
        }, 225);
        setTimeout(function () { outgoing.remove(); incoming.remove(); }, 500);
    }
    function updateClock() {
        const now = new Date(baseTime + performance.now() - elapsedStart);
        const parts = {};
        formatter.formatToParts(now).forEach(function (part) { parts[part.type] = part.value; });
        const h = Number(parts.hour) % 24;
        const period = h >= 12 ? 'PM' : 'AM';
        const values = [String(h % 12 || 12).padStart(2,'0'), parts.minute, parts.second];
        units.forEach(function (unit, index) { flip(unit, values[index]); });
        document.getElementById('pjmcTopbarPeriod').textContent = period;
        document.getElementById('pjmcTopbarDay').textContent = parts.weekday;
        document.getElementById('pjmcTopbarDate').textContent = parts.day + ' ' + parts.month + ' ' + parts.year;
        clock.setAttribute('aria-label',values.join(':') + ' ' + period + ' IST');
    }
    updateClock();
    setInterval(updateClock, 200);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) { updateClock(); requestAlign(); } });
})();
</script>
