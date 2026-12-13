
<?php
/* PJMC COMMON FIXED BOTTOM NAVIGATION
 * File: student/bottom_nav.php
 * Step 19: More + progressive Native Control Center integration.
 * Guest navigation: same UI, account popup and existing Native More.
 */

$pjmcNavPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
$pjmcNavFile = basename($pjmcNavPath);

$pjmcNavGuest =
    $pjmcNavFile === 'guest_dashboard.php' &&
    !empty($_SESSION['guest_mode']) &&
    (int)($_SESSION['student_id'] ?? 0) <= 0;

$pjmcNavHome = $pjmcNavGuest ||
    $pjmcNavFile === 'dashboard.php' ||
    (bool)preg_match('#/student/?$#', $pjmcNavPath);

$pjmcNavSignup = 'https://shivamonline.gt.tc/student/signup.php';

$pjmcNavStudy = strpos($pjmcNavPath, '/student/study/') !== false;
$pjmcNavGallery = strpos($pjmcNavPath, '/student/gallery/') !== false;
$pjmcNavProfile = $pjmcNavFile === 'profile.php';
$pjmcNavNotification = $pjmcNavFile === 'notifications.php';

// Only reuse known page counts; no extra database queries or polling.
$pjmcNavInitialCount = null;

if (!$pjmcNavGuest && $pjmcNavHome && isset($notifyCount) && is_numeric($notifyCount)) {

    $pjmcNavInitialCount = max(0, (int)$notifyCount);

} elseif (!$pjmcNavGuest && $pjmcNavNotification && isset($unreadCount) && is_numeric($unreadCount)) {

    $pjmcNavInitialCount = max(0, (int)$unreadCount);
}

?>

<style>

.bottom-nav{
    position:fixed;
    bottom:0;
    left:50%;
    transform:translateX(-50%);
    width:min(720px,100%);
    height:calc(68px + env(safe-area-inset-bottom,0px));
    padding:8px 8px calc(8px + env(safe-area-inset-bottom,0px));
    display:flex;
    justify-content:space-around;
    align-items:center;
    gap:3px;
    border-radius:20px 20px 0 0;
    background:var(--neo,#e8ecf1);
    box-shadow:0 -7px 16px var(--shadow-dark,#c3c9d1),0 -5px 14px #fff;
    z-index:99999;
    box-sizing:border-box;
}

body{
    padding-bottom:calc(82px + env(safe-area-inset-bottom,0px)) !important;
}

.bottom-nav a,
.bottom-nav button.pjmc-nav-more{
    position:relative;
    flex:1 1 0;
    min-width:0;
    min-height:48px;
    padding:6px 3px;
    border:0;
    border-radius:13px;
    color:var(--muted,#8a93a3);
    background:transparent;
    text-align:center;
    text-decoration:none;
    font-family:inherit;
    font-size:11px;
    font-weight:700;
    line-height:1.2;
    display:flex;
    flex-direction:column;
    align-items:center;
    justify-content:center;
    gap:4px;
    cursor:pointer;
    transition:transform .15s ease;
    -webkit-tap-highlight-color:transparent;
}

.bottom-nav a.active,
.bottom-nav button.pjmc-nav-more.active{
    color:var(--blue,#5b7fe0);
    background:var(--neo,#e8ecf1);
    box-shadow:inset 4px 4px 8px var(--shadow-dark,#c3c9d1),inset -4px -4px 8px #fff;
}

.bottom-nav a:active,
.bottom-nav button:active{
    transform:scale(.94);
}

.bottom-nav i{
    font-size:20px;
}

.bottom-nav .pjmc-nav-label{
    max-width:100%;
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap;
}

.bottom-nav .pjmc-nav-icon{
    position:relative;
    display:inline-flex;
    align-items:center;
    justify-content:center;
}

.pjmc-more-badge{
    position:absolute;
    top:-9px;
    left:calc(100% - 2px);
    min-width:18px;
    height:18px;
    padding:0 4px;
    box-sizing:border-box;
    border:1.5px solid white;
    border-radius:12px;
    display:grid;
    place-items:center;
    background:#d93258;
    color:white;
    font:800 10px/1 Arial,sans-serif;
    box-shadow:0 2px 6px #d9325833;
    white-space:nowrap;
}

.pjmc-more-badge[hidden]{
    display:none!important;
}

.bottom-nav :focus-visible,
.pjmc-web-more :focus-visible{
    outline:2px solid #526ce5;
    outline-offset:2px;
}

/* Browser-only fallback, until the Native bridge is connected. */

.pjmc-web-more{
    position:fixed;
    inset:auto 0 0;
    margin:0 auto;
    width:min(100%,720px);
    max-width:none;
    max-height:85vh;
    box-sizing:border-box;
    overflow:auto;
    border:1px solid rgba(255,255,255,.8);
    padding:14px 18px calc(20px + env(safe-area-inset-bottom,0px));
    border-radius:26px 26px 0 0;
    background:#f4f7fc;
    color:#263248;
    box-shadow:0 -12px 48px #26324826;
}

.pjmc-web-more:not([open]){
    display:none;
}

.pjmc-web-more::backdrop{
    background:rgba(20,30,50,.35);
    backdrop-filter:blur(5px);
}

.pjmc-web-more[open]{
    animation:pjmcMoreSlide .22s ease-out;
}

@keyframes pjmcMoreSlide{
    from{
        transform:translateY(28px);
        opacity:0;
    }
    to{
        transform:translateY(0);
        opacity:1;
    }
}

.pjmc-more-handle{
    width:38px;
    height:4px;
    margin:0 auto 16px;
    border-radius:8px;
    background:#b6c1d1;
}

.pjmc-more-heading{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:10px;
    margin-bottom:16px;
}

.pjmc-more-heading h2{
    font-size:20px;
    margin:0 0 4px;
    font-weight:800;
}

.pjmc-more-heading p{
    font-size:12px;
    margin:0;
    color:#6f7d95;
}

.pjmc-more-close{
    width:40px;
    height:40px;
    flex-shrink:0;
    border:0;
    border-radius:14px;
    background:#e4eaf4;
    color:#526079;
    cursor:pointer;
}

.pjmc-more-notification,
.pjmc-more-web-tile{
    display:flex;
    align-items:center;
    gap:12px;
    padding:15px;
    border-radius:17px;
    text-decoration:none;
    color:#344158;
    border:1px solid #dfe5f0;
    background:#fff;
}

.pjmc-more-notification{
    background:#e7edff;
    color:#354983;
    margin-bottom:12px;
}

.pjmc-more-notification>i{
    font-size:24px;
    color:#526ce5;
}

.pjmc-more-text{
    flex:1;
    min-width:0;
    display:flex;
    flex-direction:column;
    gap:4px;
}

.pjmc-more-text strong{
    font-size:15px;
}

.pjmc-more-text small{
    font-size:12px;
    color:#64748b;
}

.pjmc-more-grid{
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:10px;
}

.pjmc-more-web-tile{
    font-size:13px;
    font-weight:700;
    min-height:58px;
}

.pjmc-more-web-tile i{
    font-size:19px;
    color:#526ce5;
}

.pjmc-more-footer{
    text-align:center;
    margin:16px 0 0;
    font-size:11px;
    color:#64748b;
}

@media(max-width:600px){

    .bottom-nav{
        width:100%;
    }

    .bottom-nav a,
    .bottom-nav button.pjmc-nav-more{
        font-size:10px;
    }

    .bottom-nav i{
        font-size:19px;
    }
}

@media(prefers-reduced-motion:reduce){

    .bottom-nav a,
    .bottom-nav button,
    .pjmc-web-more[open]{
        animation:none;
        transition:none;
    }
}

/* Premium browser-only development notice. Native routing is unchanged. */

.pjmc-coming-soon{
    padding:24px 18px 8px;
    text-align:center;
    border:1px solid #fff;
    border-radius:24px;
    background:linear-gradient(145deg,#fff,#e9efff 65%,#e8f3f6);
    box-shadow:0 12px 28px #526ce514;
}

.pjmc-coming-icon{
    width:68px;
    height:68px;
    display:grid;
    place-items:center;
    margin:0 auto 16px;
    border-radius:22px;
    background:linear-gradient(145deg,#7791f4,#4e61c9);
    color:white;
    font-size:28px;
    box-shadow:0 8px 22px #526ce540;
}

.pjmc-coming-tag{
    display:inline-block;
    padding:6px 12px;
    border-radius:30px;
    background:#dfe7ff;
    color:#3c51a4;
    font-size:11px;
    font-weight:800;
    letter-spacing:.04em;
}

.pjmc-coming-soon h3{
    font-size:clamp(19px,4.8vw,24px);
    line-height:1.4;
    margin:13px 0 9px;
    color:#263248;
    font-weight:800;
}

.pjmc-coming-soon p{
    font-size:14px;
    line-height:1.8;
    color:#526079;
    margin:0 auto 20px;
    max-width:440px;
}

.pjmc-coming-ok{
    min-height:46px;
    width:min(100%,260px);
    border:0;
    border-radius:14px;
    background:linear-gradient(120deg,#526ce5,#6554c6);
    color:#fff;
    font:inherit;
    font-size:14px;
    font-weight:700;
    cursor:pointer;
    box-shadow:0 7px 16px #526ce52b;
}

.pjmc-coming-soon .pjmc-coming-brand{
    font-size:10px;
    letter-spacing:.09em;
    color:#6a7891;
    margin:16px auto 4px;
}

html[data-pjmc-theme="dark"] .pjmc-coming-soon{
    background:linear-gradient(145deg,#344460,#26334c);
    border-color:#536689;
}

html[data-pjmc-theme="dark"] .pjmc-coming-soon h3{
    color:#f1f5ff;
}

html[data-pjmc-theme="dark"] .pjmc-coming-soon p{
    color:#c1cce1;
}

html[data-pjmc-theme="dark"] .pjmc-coming-tag{
    background:#425783;
    color:#e5edff;
}

</style>

<!-- PJMC native appearance sync: no filters, no image inversion, no extra DB requests. -->

<script>
(function(){

    try {

        var mode = sessionStorage.getItem('pjmc_native_theme');

        if (mode === 'dark' || mode === 'light') {

            document.documentElement.setAttribute(
                'data-pjmc-theme',
                mode
            );

        }

    } catch (_) {}

})();
</script>

<link id="pjmc-global-theme-css"
      rel="stylesheet"
      href="/student/pjmc_global_theme.css?v=1">

<style id="pjmc-native-theme-style">

html[data-pjmc-theme="dark"] .bottom-nav {
    background:#202b40;
    box-shadow:0 -6px 22px #0a112b88;
    border-top:1px solid #455575;
}

html[data-pjmc-theme="dark"] .bottom-nav a,
html[data-pjmc-theme="dark"] .bottom-nav button.pjmc-nav-more {
    color:#b9c6df;
}

html[data-pjmc-theme="dark"] .bottom-nav a.active,
html[data-pjmc-theme="dark"] .bottom-nav button.pjmc-nav-more.active {
    background:#344563;
    color:#d6dfff;
    box-shadow:inset 0 0 0 1px #5a6e95;
}

html[data-pjmc-theme="dark"] .pjmc-web-more {
    background:#202b40;
    color:#f1f5ff;
    border-color:#516180;
}

html[data-pjmc-theme="dark"] .pjmc-more-close,
html[data-pjmc-theme="dark"] .pjmc-more-web-tile,
html[data-pjmc-theme="dark"] .pjmc-more-notification {
    background:#32435f;
    color:#eff4ff;
    border-color:#536689;
}

html[data-pjmc-theme="dark"] .pjmc-more-heading p,
html[data-pjmc-theme="dark"] .pjmc-more-text small,
html[data-pjmc-theme="dark"] .pjmc-more-footer {
    color:#b8c6df;
}

html[data-pjmc-theme="dark"] .pjmc-more-web-tile i,
html[data-pjmc-theme="dark"] .pjmc-more-notification>i {
    color:#b4c5ff;
}

<?php if ($pjmcNavHome && !$pjmcNavGuest): ?>

/* Additional Dashboard-specific refinements; shared palette is above. */

html[data-pjmc-theme="dark"] {

    color-scheme:dark;

    --neo:#24324a;
    --dark:#edf2fc;
    --title:#e8efff;
    --muted:#b6c4db;
    --blue:#b0c3ff;
    --red:#ff9a9a;
    --shadow-dark:#101a2b;

    --bs-body-color:#edf2fc;
    --bs-body-bg:#172237;
    --bs-border-color:#465572;
    --bs-secondary-color:#b6c4db;
    --bs-table-bg:transparent;
}

html[data-pjmc-theme="dark"] body {
    background:#172237;
    color:#edf2fc;
}

html[data-pjmc-theme="dark"] :is(
    .header,
    .language-btn,
    .language-menu,
    .greeting-box,
    .card-box,
    .section .card,
    .section .card.shadow,
    .dashboard-suvichar-trigger,
    .dashboard-suvichar-modal-card
) {
    background:var(--neo)!important;
    color:var(--dark);
    box-shadow:0 5px 16px #0c152755!important;
}

html[data-pjmc-theme="dark"] :is(
    .card-box i,
    .fee-status-eye,
    .profile img,
    .btn-primary,
    .btn-info,
    .dashboard-suvichar-modal-close,
    .dashboard-suvichar-textarea
) {
    box-shadow:inset 0 0 0 1px #4a5b78!important;
}

html[data-pjmc-theme="dark"] :is(
    .card-box i,
    .language-option,
    .dashboard-suvichar-modal-close
) {
    color:#b6c8ff;
}

html[data-pjmc-theme="dark"] :is(
    .language-option:hover,
    .language-option.active
) {
    background:#3c5075;
    color:#edf2ff;
}

html[data-pjmc-theme="dark"] :is(
    .greeting-sub,
    .quote-card p,
    .section p,
    .dashboard-suvichar-counter
) {
    color:var(--muted);
}

html[data-pjmc-theme="dark"] :is(
    .section .table,
    .section .table td
) {
    --bs-table-color:#edf2fc;
    --bs-table-bg:transparent;
    background:transparent;
}

html[data-pjmc-theme="dark"] .text-success {
    color:#8ce0b1!important;
}

html[data-pjmc-theme="dark"] .text-warning {
    color:#ffd39a!important;
}

html[data-pjmc-theme="dark"] .text-info {
    color:#b0c3ff!important;
}

html[data-pjmc-theme="dark"] .badge.bg-success {
    background:#244b40!important;
    color:#a6e9c4!important;
}

html[data-pjmc-theme="dark"] .btn-primary,
html[data-pjmc-theme="dark"] .btn-info {
    color:#d7e2ff!important;
}

html[data-pjmc-theme="dark"] #pjmcStudentDashboardLiveClock {
    background:#293954;
    border-color:#4a5e80;
    box-shadow:inset 0 0 0 1px #435675;
    color:#c4d3ff;
}

html[data-pjmc-theme="dark"] #pjmcStudentDashboardLiveClock .pjmc-sdc-date {
    color:#b9c9e5;
}

html[data-pjmc-theme="dark"] #pjmcStudentDashboardLiveClock :is(
    .pjmc-sdc-digit,
    .pjmc-sdc-flap-top,
    .pjmc-sdc-flap-bottom
) {
    background:linear-gradient(#263650,#384b6c);
    border-color:#586d90;
    box-shadow:none;
}

html[data-pjmc-theme="dark"] #pjmcStudentDashboardLiveClock .pjmc-sdc-colon {
    color:#b0c3ff;
}

/* Preserve the existing press-and-hold animation contrast. */

html[data-pjmc-theme="dark"] .pjmc-wave-target.pjmc-wave-active,
html[data-pjmc-theme="dark"] .pjmc-wave-target.pjmc-wave-active :is(
    .card-title,
    small,
    i,
    span
) {
    color:#fff!important;
}

<?php elseif ($pjmcNavNotification): ?>

/* Web notification page only. Native notifications use the same preference in Kotlin. */

html[data-pjmc-theme="dark"] {

    color-scheme:dark;

    --dark:#eef3ff;
    --muted:#b8c6df;
    --primary:#b0c3ff;
    --secondary:#bcaaff;
    --green:#8ce0b1;
    --glass:#26354de8;
    --border:#50627c;
}

html[data-pjmc-theme="dark"] body {

    background:
        radial-gradient(circle at 5% 5%,#293b5b,transparent 50%),
        radial-gradient(circle at 95% 35%,#302840,transparent 50%),
        #172237;

    color:#eef3ff;
}

html[data-pjmc-theme="dark"] .glass {
    box-shadow:0 8px 24px #09142566;
}

html[data-pjmc-theme="dark"] :is(
    .stat-card,
    .notification-card.is-unread
) {
    background:#2c3e59;
    border-color:#526681;
}

html[data-pjmc-theme="dark"] .notification-card.is-unread {
    border-left-color:#aabaff;
}

html[data-pjmc-theme="dark"] :is(
    .notification-icon,
    .new-badge,
    .empty-icon
) {
    background:#394d75;
    color:#d1dcff;
}

html[data-pjmc-theme="dark"] .notification-message {
    color:#d3ddee;
}

html[data-pjmc-theme="dark"] :is(
    .main-action-btn,
    .header-icon
) {
    background:linear-gradient(135deg,#4157c9,#6750b5);
    color:white;
}

html[data-pjmc-theme="dark"] .filter-btn.active {
    background:#4157c9;
    color:white;
}

html[data-pjmc-theme="dark"] .stat-value.unread {
    color:#ffd39a;
}

html[data-pjmc-theme="dark"] .notification-footer {
    border-top-color:#50627c;
}

<?php endif; ?>

</style>

<!-- =====================================================
     SHARED STUDENT / GUEST BOTTOM NAVIGATION
     ===================================================== -->

<nav id="pjmcBottomNav"
     class="bottom-nav"
     aria-label="Student navigation">

    <!-- HOME -->

    <a
        href="<?= $pjmcNavGuest
            ? '/student/guest_dashboard.php'
            : '/student/dashboard.php' ?>"

        class="<?= $pjmcNavHome ? 'active' : '' ?>"

        <?= $pjmcNavHome ? 'aria-current="page"' : '' ?>>

        <i class="fa-solid fa-house"
           aria-hidden="true"></i>

        <span class="pjmc-nav-label"
              data-i18n="home"
              data-pjmc-nav-lang="home">

            Home

        </span>

    </a>

    <!-- STUDY -->

    <a
        href="<?= $pjmcNavGuest
            ? $pjmcNavSignup
            : '/student/study/index.php' ?>"

        <?php if ($pjmcNavGuest): ?>

            data-guest-locked="study_material"
            data-event="guest_nav_study_click"
            data-page="study"
            aria-haspopup="dialog"

        <?php endif; ?>

        class="<?= $pjmcNavStudy ? 'active' : '' ?>"

        <?= $pjmcNavStudy ? 'aria-current="page"' : '' ?>>

        <i class="fa-solid fa-book-open"
           aria-hidden="true"></i>

        <span class="pjmc-nav-label"
              data-i18n="study"
              data-pjmc-nav-lang="study">

            Study

        </span>

    </a>

    <!-- MEMORY -->

    <a
        href="<?= $pjmcNavGuest
            ? $pjmcNavSignup
            : '/student/gallery/index.php' ?>"

        <?php if ($pjmcNavGuest): ?>

            data-guest-locked="gallery"
            data-event="guest_nav_gallery_click"
            data-page="gallery"
            aria-haspopup="dialog"

        <?php endif; ?>

        class="<?= $pjmcNavGallery ? 'active' : '' ?>"

        <?= $pjmcNavGallery ? 'aria-current="page"' : '' ?>>

        <i class="fa-solid fa-images"
           aria-hidden="true"></i>

        <span class="pjmc-nav-label"
              data-i18n="memory"
              data-pjmc-nav-lang="memory">

            Memory

        </span>

    </a>

    <!-- PROFILE -->

    <a
        href="<?= $pjmcNavGuest
            ? $pjmcNavSignup
            : '/student/profile.php' ?>"

        <?php if ($pjmcNavGuest): ?>

            data-guest-locked="my_profile"
            data-event="guest_nav_profile_click"
            data-page="profile"
            aria-haspopup="dialog"

        <?php endif; ?>

        class="<?= $pjmcNavProfile ? 'active' : '' ?>"

        <?= $pjmcNavProfile ? 'aria-current="page"' : '' ?>>

        <i class="fa-solid fa-user"
           aria-hidden="true"></i>

        <span class="pjmc-nav-label"
              data-i18n="profile"
              data-pjmc-nav-lang="profile">

            Profile

        </span>

    </a>

    <!-- EXISTING NATIVE MORE BUTTON -->

    <button
        type="button"
        id="pjmcMoreButton"
        class="pjmc-nav-more<?= $pjmcNavNotification ? ' active' : '' ?>"
        aria-haspopup="dialog"
        aria-expanded="false"
        aria-controls="pjmcWebMore">

        <span class="pjmc-nav-icon">

            <i class="fa-solid fa-table-cells-large"
               aria-hidden="true"></i>

            <span
                id="pjmcMoreBadge"
                class="pjmc-more-badge"

                <?= empty($pjmcNavInitialCount) ? 'hidden' : '' ?>>

                <?= $pjmcNavInitialCount > 99
                    ? '99+'
                    : (int)$pjmcNavInitialCount ?>

            </span>

        </span>

        <span class="pjmc-nav-label"
              data-pjmc-nav-lang="more">

            More

        </span>

    </button>

</nav>

<!-- =====================================================
     EXISTING BROWSER MORE FALLBACK
     ===================================================== -->

<dialog
    id="pjmcWebMore"
    class="pjmc-web-more"
    aria-labelledby="pjmcWebMoreTitle">

    <div class="pjmc-more-handle"
         aria-hidden="true"></div>

    <div class="pjmc-more-heading">

        <div>

            <h2 id="pjmcWebMoreTitle">

                PJMC Control Center

            </h2>

            <p data-pjmc-nav-lang="subtitle">

                Web experience

            </p>

        </div>

        <button
            type="button"
            class="pjmc-more-close"
            id="pjmcMoreClose"
            aria-label="Close">

            <i class="fa-solid fa-xmark"
               aria-hidden="true"></i>

        </button>

    </div>

    <div class="pjmc-coming-soon">

        <div class="pjmc-coming-icon"
             aria-hidden="true">

            <i class="fa-solid fa-rocket"></i>

        </div>

        <span class="pjmc-coming-tag"
              data-pjmc-nav-lang="comingTag">

            Coming soon

        </span>

        <h3 data-pjmc-nav-lang="comingTitle">

            A better experience is on the way

        </h3>

        <p data-pjmc-nav-lang="comingMessage">

            We're working on this feature to make your
            PJMC experience even better.
            Look forward to it in an upcoming update.

        </p>

        <button
            type="button"
            class="pjmc-coming-ok"
            id="pjmcComingOk"
            data-pjmc-nav-lang="comingOk">

            Got it

        </button>

        <p class="pjmc-coming-brand">

            PJMC &middot; Student Portal

        </p>

    </div>

</dialog>

<script>

(function(){

    'use strict';

    const nav =
        document.getElementById('pjmcBottomNav');

    const more =
        document.getElementById('pjmcMoreButton');

    const badge =
        document.getElementById('pjmcMoreBadge');

    const dialog =
        document.getElementById('pjmcWebMore');

    const close =
        document.getElementById('pjmcMoreClose');

    const comingOk =
        document.getElementById('pjmcComingOk');

    /*
    |--------------------------------------------------------------------------
    | LANGUAGE DATA
    |--------------------------------------------------------------------------
    */

    const labels = {

        hi:{

            home:'होम',

            study:'पढ़ाई',

            memory:'यादें',

            profile:'प्रोफाइल',

            more:'अधिक',

            notifications:'सूचनाएँ',

            subtitle:'वेब संस्करण',

            comingTag:'जल्द आ रहा है',

            comingTitle:'एक बेहतर अनुभव की तैयारी',

            comingMessage:'आपके PJMC अनुभव को और बेहतर बनाने के लिए इस सुविधा पर कार्य चल रहा है। यह सुविधा आपको आगामी अपडेट में देखने को मिलेगी।',

            comingOk:'ठीक है',

            webFooter:'Native Settings Android App में उपलब्ध हैं।',

            view:'सूचनाएँ देखें',

            unread:'अपठित',

            zero:'कोई अपठित सूचना नहीं',

            close:'बंद करें'
        },

        mai:{

            home:'घर',

            study:'पढ़ाई',

            memory:'पुरान याद',

            profile:'हमर परिचय',

            more:'आओर',

            notifications:'सूचना सभ',

            subtitle:'वेब संस्करण',

            comingTag:'जल्द आबि रहल अछि',

            comingTitle:'एक बेहतर अनुभवक तैयारी',

            comingMessage:'अहाँक PJMC अनुभव केँ आरो नीक बनेबाक लेल एहि सुविधा पर काज चलि रहल अछि। ई सुविधा आगामी अपडेट मे देखय लेल भेटत।',

            comingOk:'ठीक अछि',

            webFooter:'Native Settings Android App मे उपलब्ध अछि।',

            view:'सूचना देखू',

            unread:'बिनु पढ़ल',

            zero:'कोनो बिनु पढ़ल सूचना नहि',

            close:'बंद करू'
        },

        en:{

            home:'Home',

            study:'Study',

            memory:'Memory',

            profile:'Profile',

            more:'More',

            notifications:'Notifications',

            subtitle:'Web experience',

            comingTag:'Coming soon',

            comingTitle:'A better experience is on the way',

            comingMessage:'We are working on this feature to make your PJMC experience even better. Look forward to it in an upcoming update.',

            comingOk:'Got it',

            webFooter:'Native settings are available in the Android app.',

            view:'View notifications',

            unread:'unread',

            zero:'No unread notifications',

            close:'Close'
        }

    };

    /*
    |--------------------------------------------------------------------------
    | MODE AND STATE
    |--------------------------------------------------------------------------
    */

    const guest =
        <?= $pjmcNavGuest ? 'true' : 'false' ?>;

    let count =
        <?= json_encode($pjmcNavInitialCount) ?>;

    let nativeCount = false;

    let observer = null;

    let previousFocus = null;

    let lastLanguage = null;

    let languageSyncing = false;

    const validLanguage = value =>

        typeof value === 'string' &&

        Object.prototype.hasOwnProperty.call(
            labels,
            value
        );

    function dictionary(){

        return labels[lastLanguage] || labels.hi;

    }

    /*
    |--------------------------------------------------------------------------
    | SHARED LANGUAGE SYNCHRONIZATION
    |--------------------------------------------------------------------------
    | Existing Student and Native language keys retained.
    |--------------------------------------------------------------------------
    */

    function syncLanguage(requested){

        if(languageSyncing){
            return lastLanguage;
        }

        languageSyncing = true;

        try {

            const a =
                localStorage.getItem('pjmc_language');

            const b =
                localStorage.getItem('studentLoginLanguage');

            let lang =
                validLanguage(requested)
                    ? requested
                    : null;

            if(!lang){

                /*
                | Prefer whichever language key changed since
                | the last synchronized state.
                */

                if(
                    lastLanguage &&
                    a === lastLanguage &&
                    validLanguage(b) &&
                    b !== lastLanguage
                ){

                    lang = b;

                } else {

                    lang =
                        validLanguage(a)
                            ? a
                            : validLanguage(b)
                                ? b
                                : lastLanguage || 'hi';
                }
            }

            const changed =
                a !== lang || b !== lang;

            const previous =
                lastLanguage;

            lastLanguage = lang;

            if(a !== lang){

                localStorage.setItem(
                    'pjmc_language',
                    lang
                );

            }

            if(b !== lang){

                localStorage.setItem(
                    'studentLoginLanguage',
                    lang
                );

            }

            if(
                (validLanguage(requested) || changed) &&
                typeof window.setLanguage === 'function'
            ){

                try {

                    window.setLanguage(lang);

                } catch (_) {}

            }

            if(
                location.pathname === '/student/notifications.php' &&
                document.body
            ){

                ['hi','mai','en'].forEach(v =>

                    document.body.classList.toggle(
                        'lang-' + v,
                        v === lang
                    )

                );

                if(document.documentElement.lang !== lang){

                    document.documentElement.lang = lang;

                }
            }

            render();

            if(changed){

                try {

                    window.dispatchEvent(
                        new Event('storage')
                    );

                } catch (_) {}

            }

            if(previous !== lang || changed){

                try {

                    window.dispatchEvent(
                        new CustomEvent(
                            'pjmc-language-changed',
                            {detail:lang}
                        )
                    );

                } catch (_) {}

            }

            return (

                localStorage.getItem('pjmc_language') === lang &&

                localStorage.getItem('studentLoginLanguage') === lang

            ) ? lang : null;

        } catch (_) {

            return null;

        } finally {

            languageSyncing = false;

        }
    }

    /*
    |--------------------------------------------------------------------------
    | NAVIGATION RENDER
    |--------------------------------------------------------------------------
    */

    function render(){

        const dict = dictionary();

        [nav,dialog].forEach(root =>

            root.querySelectorAll(
                '[data-pjmc-nav-lang]'
            ).forEach(el => {

                const value =
                    dict[el.dataset.pjmcNavLang];

                if(value && el.textContent !== value){

                    el.textContent = value;

                }

            })

        );

        close.setAttribute(
            'aria-label',
            dict.close
        );

        /*
        | Guest never displays a Student notification badge.
        */

        badge.hidden =

            guest ||

            !(Number.isSafeInteger(count) && count > 0);

        badge.textContent =

            badge.hidden

                ? ''

                : count > 99

                    ? '99+'

                    : String(count);

        more.setAttribute(

            'aria-label',

            dict.more + (

                !guest && count > 0

                    ? ' · ' + count + ' ' + dict.unread

                    : ''

            )

        );
    }

    /*
    |--------------------------------------------------------------------------
    | NOTIFICATION COUNT
    |--------------------------------------------------------------------------
    */

    function setCount(value){

        if(guest){

            count = null;

            render();

            return;
        }

        if(value === null){

            count = null;

            render();

            return;
        }

        if(
            typeof value === 'number' &&
            Number.isSafeInteger(value) &&
            value >= 0
        ){

            count = value;

            render();

        }
    }

    /*
    |--------------------------------------------------------------------------
    | EXISTING MAINACTIVITY BRIDGE
    |--------------------------------------------------------------------------
    | Same bridge name and methods.
    | Guest ignores incoming native notification counts.
    |--------------------------------------------------------------------------
    */

    window.PJMCBottomNav = {

        syncLanguage:syncLanguage,

        setNativeUnreadCount:function(value){

            if(guest){
                return;
            }

            if(

                value !== null &&

                !(
                    typeof value === 'number' &&
                    Number.isSafeInteger(value) &&
                    value >= 0
                )

            ){

                return;

            }

            nativeCount = value !== null;

            setCount(value);

            if(!nativeCount){

                readWebCount();

            }
        }

    };

    /*
    |--------------------------------------------------------------------------
    | EXISTING WEB NOTIFICATION COUNT
    |--------------------------------------------------------------------------
    */

    function readWebCount(){

        if(guest || nativeCount){
            return;
        }

        const dashboard =
            document.getElementById(
                'pjmcDashboardNotificationWidgetCount'
            );

        const notificationPage =
            document.getElementById(
                'notificationList'
            );

        if(dashboard){

            const text =
                dashboard.textContent.trim();

            setCount(
                /^\d+$/.test(text)
                    ? Number(text)
                    : null
            );

        } else if(notificationPage){

            setCount(

                notificationPage.querySelectorAll(

                    '.notification-card[data-status="unread"]'

                ).length

            );

        }
    }

    /*
    |--------------------------------------------------------------------------
    | NOTIFICATION MUTATION OBSERVER
    |--------------------------------------------------------------------------
    | No notification observer is attached in Guest Mode.
    |--------------------------------------------------------------------------
    */

    function connectWebCount(){

        if(observer){

            observer.disconnect();

        }

        if(guest){

            return;

        }

        const target =

            document.getElementById(
                'pjmcDashboardNotificationWidgetCount'
            ) ||

            document.getElementById(
                'notificationList'
            );

        if(
            target &&
            typeof MutationObserver === 'function'
        ){

            observer =
                new MutationObserver(readWebCount);

            observer.observe(

                target,

                {
                    childList:true,
                    subtree:true,
                    characterData:true,
                    attributes:true,
                    attributeFilter:['data-status']
                }

            );

        }

        readWebCount();

    }

    /*
    |--------------------------------------------------------------------------
    | BROWSER MORE FALLBACK
    |--------------------------------------------------------------------------
    */

    function openWeb(){

        const fallback =

            guest

                ? '/student/guest_dashboard.php'

                : '/student/notifications.php';

        if(dialog.open){

            return;

        }

        previousFocus =
            document.activeElement;

        if(typeof dialog.showModal === 'function'){

            try {

                dialog.showModal();

            } catch (_) {

                location.assign(fallback);

                return;
            }

        } else {

            location.assign(fallback);

            return;

        }

        more.setAttribute(
            'aria-expanded',
            'true'
        );

        more.classList.add('active');

        close.focus();

    }

    /*
    |--------------------------------------------------------------------------
    | DIRECT NATIVE MORE BUTTON
    |--------------------------------------------------------------------------
    |
    | Same Native Route for Student and Guest.
    |
    | MainActivity.kt is NOT modified.
    | NativeControlCenter.kt is NOT modified.
    |
    |--------------------------------------------------------------------------
    */

    more.addEventListener('click',function(event){

        /*
        | Guest analytics uses the existing dashboard helper.
        */

        if(
            guest &&
            typeof window.guestEvent === 'function'
        ){

            window.guestEvent(
                'guest_more_open',
                'guest_dashboard'
            );

        }

        /*
        | New native build: direct same-origin route,
        | handled by Android WebView.
        |
        | There is no new PHP endpoint to create.
        */

        if(

            window.top === window &&

            /(?:^|\s)PJMCNativeMore\/1(?:\s|$)/.test(
                navigator.userAgent
            )

        ){

            event.preventDefault();

            const rect =
                more.getBoundingClientRect();

            const lang =

                syncLanguage(null) ||

                lastLanguage ||

                'hi';

            const params =
                new URLSearchParams({

                    lang:lang,

                    x:String(
                        rect.left + rect.width / 2
                    ),

                    y:String(
                        rect.top + rect.height / 2
                    ),

                    w:String(
                        window.innerWidth
                    ),

                    h:String(
                        window.innerHeight
                    )

                });

            window.location.assign(

                '/student/__pjmc_native_control_center__?' +

                params.toString()

            );

            return;

        }

        /*
        | Preserve the old bridge for earlier
        | compatible app builds.
        */

        try {

            if(

                window.PJMCControlCenter &&

                typeof window.PJMCControlCenter.postMessage
                    === 'function'

            ){

                window.PJMCControlCenter.postMessage(
                    'open'
                );

                return;

            }

        } catch (_) {}

        /*
        | Normal browser retains existing Coming Soon popup.
        */

        openWeb();

    });

    /*
    |--------------------------------------------------------------------------
    | DIALOG CLOSE
    |--------------------------------------------------------------------------
    */

    close.addEventListener(

        'click',

        () => dialog.close()

    );

    comingOk.addEventListener(

        'click',

        () => dialog.close()

    );

    dialog.addEventListener('click',e => {

        if(e.target === dialog){

            const r =
                dialog.getBoundingClientRect();

            if(

                e.clientX < r.left ||

                e.clientX > r.right ||

                e.clientY < r.top ||

                e.clientY > r.bottom

            ){

                dialog.close();

            }
        }
    });

    dialog.addEventListener('close',function(){

        more.setAttribute(
            'aria-expanded',
            'false'
        );

        more.classList.toggle(

            'active',

            <?= $pjmcNavNotification ? 'true' : 'false' ?>

        );

        if(previousFocus && previousFocus.isConnected){

            previousFocus.focus();

        }

    });

    /*
    |--------------------------------------------------------------------------
    | STORAGE / FOREGROUND SYNC
    |--------------------------------------------------------------------------
    */

    window.addEventListener(

        'storage',

        () => syncLanguage(null)

    );

    window.addEventListener('focus',() => {

        syncLanguage(null);

        readWebCount();

    });

    document.addEventListener(

        'visibilitychange',

        () => {

            if(!document.hidden){

                syncLanguage(null);

                readWebCount();

            }

        }

    );

    /*
    |--------------------------------------------------------------------------
    | LANGUAGE OBSERVER
    |--------------------------------------------------------------------------
    */

    if(typeof MutationObserver === 'function'){

        const langObserver =

            new MutationObserver(

                () => syncLanguage(null)

            );

        langObserver.observe(

            document.documentElement,

            {
                attributes:true,
                attributeFilter:['lang']
            }

        );

        if(document.body){

            langObserver.observe(

                document.body,

                {
                    attributes:true,
                    attributeFilter:['class']
                }

            );

        }

        const languageLabel =

            document.getElementById(
                'currentLanguage'
            );

        if(languageLabel){

            langObserver.observe(

                languageLabel,

                {
                    childList:true,
                    characterData:true,
                    subtree:true
                }

            );

        }
    }

    /*
    |--------------------------------------------------------------------------
    | INITIALIZE
    |--------------------------------------------------------------------------
    */

    syncLanguage(null);

    function ready(){

        syncLanguage(null);

        connectWebCount();

    }

    if(document.readyState === 'loading'){

        document.addEventListener(

            'DOMContentLoaded',

            ready,

            {once:true}

        );

    } else {

        ready();

    }

})();

</script>
