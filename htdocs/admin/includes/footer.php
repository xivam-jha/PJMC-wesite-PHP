<?php
/* =========================================================
   PJMC ERP - FIXED PREMIUM 3D GLASS BOTTOM NAVIGATION
   File: /admin/includes/footer.php
   Include once, on authenticated admin pages, before </body>.
   No SQL, external library or new API required.
========================================================= */
if (defined('PJMC_ADMIN_FOOTER_RENDERED')) {
    return;
}
define('PJMC_ADMIN_FOOTER_RENDERED', true);

/* Existing Dashboard Quick Action destinations. */
$pjmcFooterItems = [
    [
        'label' => 'Students',
        'title' => 'Manage Students',
        'icon' => 'fa-users',
        'href' => '/admin/students/index.php',
        'section' => '/admin/students/',
    ],
    [
        'label' => 'Fees',
        'title' => 'Manage Fees',
        'icon' => 'fa-indian-rupee-sign',
        'href' => '/admin/fees/index.php',
        'section' => '/admin/fees/',
    ],
    [
        'label' => 'Notice',
        'title' => 'Send Notice',
        'icon' => 'fa-bullhorn',
        'href' => '/admin/notifications/add.php',
        'section' => '/admin/notifications/',
    ],
    [
        'label' => 'Messages',
        'title' => 'Open Admin Chat',
        'icon' => 'fa-comments',
        'href' => 'https://shivamonline.gt.tc/firebase/firebase_admin_msg.php',
        'section' => '/firebase/firebase_admin_msg.php',
    ],
];

$pjmcFooterPath = (string) (parse_url(
    (string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH
) ?? '');
$pjmcFooterEscape = static function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
?>

<style id="pjmcAdminFooterStyles">
/* =========================================================
   SCOPED GLASS THEME - does not restyle other navbars
========================================================= */
#pjmcAdminFooter,
#pjmcAdminFooter *,
#pjmcAdminFooter *::before,
#pjmcAdminFooter *::after {
    box-sizing: border-box;
}

#pjmcAdminFooter {
    --footer-blue: #3267ce;
    --footer-ink: #344f83;
    --footer-left: 0px;
    --footer-right: 0px;
    position: fixed;
    left: calc(var(--footer-left) + max(8px, env(safe-area-inset-left, 0px)));
    right: calc(var(--footer-right) + max(8px, env(safe-area-inset-right, 0px)));
    bottom: max(8px, env(safe-area-inset-bottom, 0px));
    z-index: 1035;
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    align-items: stretch;
    gap: 5px;
    padding: 7px;
    margin: 0;
    border: 1px solid rgba(255,255,255,.98);
    border-radius: 24px;
    background: linear-gradient(150deg, rgba(255,255,255,.97), rgba(225,234,248,.95));
    -webkit-backdrop-filter: blur(18px) saturate(135%);
    backdrop-filter: blur(18px) saturate(135%);
    box-shadow: 0 -3px 18px rgba(84,108,152,.12),
                0 8px 24px rgba(83,106,149,.22),
                inset 0 2px 2px rgba(255,255,255,.96),
                inset 0 -2px 3px rgba(150,170,204,.15);
    isolation: isolate;
    font-family: inherit;
}

/* Fallback desktop alignment before JS; mobile always uses full width. */
@media (min-width: 769px) {
    body:has(#adminSidebar) #pjmcAdminFooter {
        --footer-left: var(--sidebar-width, 270px);
    }
    body.pjmc-footer-has-sidebar #pjmcAdminFooter {
        --footer-left: var(--sidebar-width, 270px);
    }
    body.pjmc-sidebar-collapsed #pjmcAdminFooter {
        --footer-left: 78px;
    }
}

/* =========================================================
   NAVIGATION LINKS + RAISED 3D ICON WELLS
========================================================= */
#pjmcAdminFooter .pjmc-footer-link {
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 5px;
    min-width: 0;
    min-height: 65px;
    padding: 6px 2px 5px;
    border: 1px solid transparent;
    border-radius: 17px;
    color: var(--footer-ink);
    text-decoration: none;
    text-align: center;
    -webkit-tap-highlight-color: transparent;
    transition: background .2s ease, box-shadow .2s ease, color .2s ease;
    touch-action: manipulation;
}

#pjmcAdminFooter .pjmc-footer-icon {
    position: relative;
    display: grid;
    place-items: center;
    flex: 0 0 auto;
    width: 40px;
    height: 40px;
    border: 1px solid rgba(255,255,255,.98);
    border-radius: 14px;
    background: linear-gradient(145deg, #ffffff, #dbe6f8);
    color: var(--footer-blue);
    box-shadow: 4px 5px 10px rgba(100,125,171,.22),
                -3px -3px 9px rgba(255,255,255,.93),
                inset 0 1px 2px #fff;
    font-size: 18px;
    line-height: 1;
    overflow: hidden;
    transition: transform .25s cubic-bezier(.2,.8,.25,1.25), box-shadow .2s ease;
}

#pjmcAdminFooter .pjmc-footer-icon::after {
    content: '';
    position: absolute;
    inset: 0;
    background: linear-gradient(135deg, rgba(255,255,255,.55), transparent 55%);
    pointer-events: none;
}

#pjmcAdminFooter .pjmc-footer-label {
    display: block;
    width: 100%;
    font-size: 12px;
    font-weight: 700;
    line-height: 1.2;
    overflow-wrap: anywhere;
}

/* =========================================================
   ACTIVE SECTION AND TOUCH ANIMATION
========================================================= */
#pjmcAdminFooter .pjmc-footer-link.is-active {
    color: #1e50ac;
    border-color: rgba(255,255,255,.9);
    background: linear-gradient(145deg, rgba(221,233,255,.95), rgba(238,245,255,.9));
    box-shadow: inset 2px 2px 7px rgba(107,140,196,.12),
                inset -2px -2px 7px rgba(255,255,255,.9);
}

#pjmcAdminFooter .pjmc-footer-link.is-active .pjmc-footer-icon {
    color: #fff;
    background: linear-gradient(145deg, #6e9bf1, #3267ce);
    border-color: rgba(255,255,255,.75);
    box-shadow: 0 5px 12px rgba(50,103,206,.26), inset 0 1px 2px rgba(255,255,255,.5);
}

#pjmcAdminFooter .pjmc-footer-link.is-active::before {
    content: '';
    position: absolute;
    top: 2px;
    width: 19px;
    height: 3px;
    border-radius: 5px;
    background: #3267ce;
}

@media (hover: hover) {
    #pjmcAdminFooter .pjmc-footer-link:hover {
        background-color: rgba(255,255,255,.5);
        color: #204ea7;
    }
    #pjmcAdminFooter .pjmc-footer-link:hover .pjmc-footer-icon {
        transform: translateY(-2px);
    }
}

#pjmcAdminFooter .pjmc-footer-link:active .pjmc-footer-icon {
    transform: translateY(1px) scale(.91);
    box-shadow: inset 2px 3px 7px rgba(62,94,152,.24);
}

#pjmcAdminFooter .pjmc-footer-link:focus-visible {
    outline: 2px solid #3267ce;
    outline-offset: -2px;
}

#pjmcAdminFooter.pjmc-footer-enter .pjmc-footer-link {
    animation: pjmcFooterAppear .34s cubic-bezier(.2,.8,.2,1) both;
    animation-delay: calc(var(--item-order, 0) * 45ms);
}

@keyframes pjmcFooterAppear {
    from { opacity: 0; transform: translateY(7px); }
    to { opacity: 1; transform: translateY(0); }
}

/* Reserve actual footer height to avoid covering bottom content. */
#pjmcAdminFooterSpacer {
    display: block;
    width: 100%;
    height: calc(105px + env(safe-area-inset-bottom, 0px));
    flex-shrink: 0;
    pointer-events: none;
}

/* Temporary compatibility with the previously supplied Dashboard.
   The next Dashboard replacement will remove these elements in PHP.
   Do not hide any other page's controls. */
body.pjmc-dashboard-page:has(#pjmcAdminFooter) .pjmc-dash section[aria-label="Quick actions"],
body:has(#pjmcAdminFooter) #pjmcAdminLiveMsgBubble {
    display: none !important;
}
body.pjmc-dashboard-page.pjmc-footer-installed .pjmc-dash section[aria-label="Quick actions"],
body.pjmc-footer-installed #pjmcAdminLiveMsgBubble {
    display: none !important;
}

@media (min-width: 1000px) {
    #pjmcAdminFooter {
        gap: 10px;
        padding: 8px 12px;
    }
    #pjmcAdminFooter .pjmc-footer-link {
        flex-direction: row;
        min-height: 56px;
        gap: 10px;
        padding: 7px 10px;
    }
    #pjmcAdminFooter .pjmc-footer-label {
        width: auto;
        font-size: 13px;
    }
}

@media (max-width: 350px) {
    #pjmcAdminFooter { gap: 2px; padding: 5px; border-radius: 19px; }
    #pjmcAdminFooter .pjmc-footer-link { min-height: 58px; gap: 4px; }
    #pjmcAdminFooter .pjmc-footer-icon { width: 34px; height: 34px; font-size: 15px; border-radius: 11px; }
    #pjmcAdminFooter .pjmc-footer-label { font-size: 11px; }
}

@media (prefers-reduced-motion: reduce) {
    #pjmcAdminFooter *, #pjmcAdminFooter *::before, #pjmcAdminFooter *::after {
        animation: none !important;
        transition: none !important;
    }
}
</style>

<!-- =========================================================
     FIXED ADMIN QUICK ACTIONS
========================================================= -->
<nav id="pjmcAdminFooter" aria-label="Admin quick navigation">
    <?php foreach ($pjmcFooterItems as $pjmcFooterIndex => $pjmcFooterItem): ?>
        <?php
        $pjmcFooterSection = $pjmcFooterItem['section'];
        $pjmcFooterActive = substr($pjmcFooterSection, -1) === '/'
            ? strpos($pjmcFooterPath, $pjmcFooterSection) === 0
            : $pjmcFooterPath === $pjmcFooterSection;
        ?>
        <a
            class="pjmc-footer-link<?= $pjmcFooterActive ? ' is-active' : '' ?>"
            href="<?= $pjmcFooterEscape($pjmcFooterItem['href']) ?>"
            title="<?= $pjmcFooterEscape($pjmcFooterItem['title']) ?>"
            style="--item-order:<?= (int) $pjmcFooterIndex ?>"
            <?= $pjmcFooterActive ? 'aria-current="true"' : '' ?>
        >
            <span class="pjmc-footer-icon" aria-hidden="true">
                <i class="fa-solid <?= $pjmcFooterEscape($pjmcFooterItem['icon']) ?>"></i>
            </span>
            <span class="pjmc-footer-label"><?= $pjmcFooterEscape($pjmcFooterItem['label']) ?></span>
        </a>
    <?php endforeach; ?>
</nav>
<div id="pjmcAdminFooterSpacer" aria-hidden="true"></div>

<script>
(function () {
    'use strict';

    const footer = document.getElementById('pjmcAdminFooter');
    const spacer = document.getElementById('pjmcAdminFooterSpacer');
    if (!footer || !spacer || footer.dataset.ready) return;
    footer.dataset.ready = '1';

    const main = document.querySelector('.main-content');
    const sidebar = document.getElementById('adminSidebar');
    const mobile = window.matchMedia('(max-width: 768px)');

    document.body.classList.add('pjmc-footer-installed');
    if (sidebar) document.body.classList.add('pjmc-footer-has-sidebar');

    /* Keep the spacer inside the scrolling main content where possible,
       but keep the fixed nav outside transformed parent containers. */
    if (main) main.appendChild(spacer);
    if (footer.parentElement !== document.body) document.body.appendChild(footer);

    let queued = false;
    function syncFooter() {
        let left = 0;
        let right = 0;
        if (!mobile.matches && main) {
            const rect = main.getBoundingClientRect();
            if (rect.width > 0) {
                left = Math.max(0, rect.left);
                right = Math.max(0, document.documentElement.clientWidth - rect.right);
            }
        }
        footer.style.setProperty('--footer-left', left + 'px');
        footer.style.setProperty('--footer-right', right + 'px');
        const bottom = parseFloat(getComputedStyle(footer).bottom) || 8;
        spacer.style.height = (Math.ceil(footer.getBoundingClientRect().height) + bottom + 12) + 'px';
    }
    function requestSync() {
        if (queued) return;
        queued = true;
        requestAnimationFrame(function () {
            queued = false;
            syncFooter();
        });
    }
    window.addEventListener('resize', requestSync, {passive:true});
    if (window.visualViewport) window.visualViewport.addEventListener('resize', requestSync, {passive:true});
    if (window.ResizeObserver) {
        const observer = new ResizeObserver(requestSync);
        observer.observe(footer);
        if (main) observer.observe(main);
        if (sidebar) observer.observe(sidebar);
    }
    if (window.MutationObserver) {
        new MutationObserver(requestSync).observe(document.body, {
            attributes:true,
            attributeFilter:['class']
        });
    }
    if (main) main.addEventListener('transitionend', requestSync);
    if (sidebar) sidebar.addEventListener('transitionend', requestSync);
    syncFooter();
    footer.classList.add('pjmc-footer-enter');
    requestSync();
})();
</script>
