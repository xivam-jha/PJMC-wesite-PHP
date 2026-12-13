<?php
/* =========================================================
   PJMC ERP — PREMIUM LIGHT GLASS SIDEBAR
   Replacement for admin/includes/sidebar.php
   Requires the existing admin session and $conn (PDO).
========================================================= */

$pjmcSidebarEscape = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

$pjmcSidebarName = trim((string)($_SESSION['admin_name'] ?? 'Administrator'));
if ($pjmcSidebarName === '') {
    $pjmcSidebarName = 'Administrator';
}
$pjmcSidebarInitial = function_exists('mb_substr')
    ? mb_substr($pjmcSidebarName, 0, 1, 'UTF-8')
    : substr($pjmcSidebarName, 0, 1);
$pjmcSidebarPhotoFile = dirname(__DIR__) . '/profilephoto/profilephoto.jpg';
$pjmcSidebarPhotoUrl = '';
if (is_file($pjmcSidebarPhotoFile) && is_readable($pjmcSidebarPhotoFile)) {
    $pjmcSidebarPhotoUrl = '/admin/profilephoto/profilephoto.jpg?v=' . (string)filemtime($pjmcSidebarPhotoFile);
}

/* =========================================================
   EXISTING LIVE PENDING COUNTERS
========================================================= */
$pjmcSidebarPendingStudents = null;
$pjmcSidebarPendingQuotes = null;
try {
    $pjmcSidebarPendingStudents = (int)$conn->query("
        SELECT COUNT(*)
        FROM students
        WHERE approval_status='Pending'
    ")->fetchColumn();
} catch (Throwable $e) {
    // Keep other menu options available when a query fails.
}
try {
    $pjmcSidebarPendingQuotes = (int)$conn->query("
        SELECT COUNT(*)
        FROM student_quote_submissions
        WHERE TRIM(LOWER(status))='pending'
    ")->fetchColumn();
} catch (Throwable $e) {
    // Do not display an invented count.
}

/* =========================================================
   PHOTO HISTORY: original table and calculations preserved.
   Only initialize the table when the COUNT query fails with
   MySQL missing-table error. Cache filesystem size for 30s.
========================================================= */
$pjmcSidebarPhotoTotal = null;
$pjmcSidebarPhotoBytes = null;
$pjmcSidebarPhotoTop = [];
$pjmcSidebarPhotoTopAvailable = false;
try {
    try {
        $pjmcSidebarPhotoTotal = (int)$conn->query(
            'SELECT COUNT(*) FROM student_photo_history'
        )->fetchColumn();
    } catch (PDOException $e) {
        if ((string)$e->getCode() !== '42S02') {
            throw $e;
        }
        $conn->exec("
            CREATE TABLE IF NOT EXISTS student_photo_history (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                student_id INT NOT NULL,
                photo VARCHAR(255) NOT NULL,
                uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_student_id (student_id),
                KEY idx_uploaded_at (uploaded_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pjmcSidebarPhotoTotal = (int)$conn->query(
            'SELECT COUNT(*) FROM student_photo_history'
        )->fetchColumn();
    }

    $pjmcSidebarCache = $_SESSION['pjmc_sidebar_photo_size_v1'] ?? null;
    if (is_array($pjmcSidebarCache)
        && ($pjmcSidebarCache['count'] ?? null) === $pjmcSidebarPhotoTotal
        && isset($pjmcSidebarCache['bytes'], $pjmcSidebarCache['time'])
        && time() - (int)$pjmcSidebarCache['time'] < 30
        && time() >= (int)$pjmcSidebarCache['time']) {
        $pjmcSidebarPhotoBytes = (int)$pjmcSidebarCache['bytes'];
    } else {
        $pjmcSidebarSize = 0;
        $pjmcSidebarStorageStmt = $conn->query('SELECT photo FROM student_photo_history');
        while ($pjmcSidebarPhotoRow = $pjmcSidebarStorageStmt->fetch(PDO::FETCH_ASSOC)) {
            $pjmcSidebarStoredFile = dirname(__DIR__, 2) . '/uploads/students/' . basename((string)$pjmcSidebarPhotoRow['photo']);
            if (is_file($pjmcSidebarStoredFile)) {
                $pjmcSidebarFileSize = @filesize($pjmcSidebarStoredFile);
                if ($pjmcSidebarFileSize !== false) {
                    $pjmcSidebarSize += (int)$pjmcSidebarFileSize;
                }
            }
        }
        $pjmcSidebarPhotoBytes = $pjmcSidebarSize;
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['pjmc_sidebar_photo_size_v1'] = [
                'count' => $pjmcSidebarPhotoTotal,
                'bytes' => $pjmcSidebarPhotoBytes,
                'time' => time(),
            ];
        }
    }
} catch (Throwable $e) {
    // Show an unavailable state instead of a misleading zero.
}
try {
    $pjmcSidebarTopStmt = $conn->query("
        SELECT sph.student_id, s.student_name, COUNT(*) AS photo_count
        FROM student_photo_history sph
        INNER JOIN students s ON s.id = sph.student_id
        GROUP BY sph.student_id, s.student_name
        ORDER BY photo_count DESC, s.student_name ASC
        LIMIT 5
    ");
    if ($pjmcSidebarTopStmt) {
        $pjmcSidebarPhotoTop = $pjmcSidebarTopStmt->fetchAll(PDO::FETCH_ASSOC);
        $pjmcSidebarPhotoTopAvailable = true;
    }
} catch (Throwable $e) {
    // The Manage link remains accessible.
}

/* =========================================================
   MENU ARRANGEMENT — existing routes only
   Format: label, absolute admin route, Font Awesome icon,
   optional badge. Duplicate shortcuts are intentional.
========================================================= */
$pjmcSidebarGroups = [
    'students' => [
        'title' => 'Student Management',
        'icon' => 'fa-user-graduate',
        'tone' => 'blue',
        'items' => [
            ['All Students', '/admin/students/index.php', 'fa-users'],
            ['Pending Students', '/admin/students/pending.php', 'fa-user-clock', $pjmcSidebarPendingStudents],
            ['Photo Storage', '/admin/students/photo_storage.php', 'fa-camera-retro'],
        ],
    ],
    'finance' => [
        'title' => 'Fees & Finance',
        'icon' => 'fa-wallet',
        'tone' => 'green',
        'items' => [
            ['Fees Management', '/admin/fees/index.php', 'fa-indian-rupee-sign'],
            ['Auto Monthly Fees', '/admin/fees/auto_monthly_fee.php', 'fa-clock-rotate-left'],
            ['Fee PDF Import', '/admin/fees/fees_import/index.php', 'fa-file-import'],
            ['Thermal Bill Settings', '/admin/fees/thermal_settings.php', 'fa-receipt'],
        ],
    ],
    'academic' => [
        'title' => 'Academic Management',
        'icon' => 'fa-book-open',
        'tone' => 'purple',
        'items' => [
            ['Study Material', '/admin/study/index.php', 'fa-book-open'],
            ['Homework', '/admin/study/homework/index.php', 'fa-book-open-reader'],
            ['Results', '/admin/results/index.php', 'fa-square-poll-vertical'],
            ['Study Views', '/admin/study/views.php', 'fa-chart-line'],
        ],
    ],
    'communication' => [
    'title' => 'Communication',
    'icon' => 'fa-bell',
    'tone' => 'orange',
    'items' => [
        ['Create Notification', '/admin/notifications/add.php', 'fa-bell'],
        ['Notification List', '/admin/notifications/index.php', 'fa-list-ul'],
        ['PJMC Status', '/student/dashboard.php', 'fa-circle-notch'],
        ['Video Offer', '/admin/video_offers/index.php', 'fa-bullhorn'],
    ],
],
    'engagement' => [
        'title' => 'Student Engagement',
        'icon' => 'fa-star',
        'tone' => 'pink',
        'items' => [
            ['Pending Suvichar', '/admin/suvichar/index.php', 'fa-lightbulb', $pjmcSidebarPendingQuotes],
            ['Upcoming Events', '/admin/upcoming_events/index.php', 'fa-calendar-days'],
            ['Student Art', '/admin/student_art/index.php', 'fa-palette'],
            ['Reviews', '/admin/reviews/index.php', 'fa-star'],
        ],
    ],
    'media' => [
        'title' => 'Media & Documents',
        'icon' => 'fa-folder-open',
        'tone' => 'cyan',
        'items' => [
            ['Documents', '/admin/documents/index.php', 'fa-folder-open'],
            ['Gallery', '/admin/gallery/index.php', 'fa-images'],
        ],
    ],
    'website' => [
        'title' => 'Website Management',
        'icon' => 'fa-globe',
        'tone' => 'indigo',
        'items' => [
            ['Homepage', '/admin/website/index.php', 'fa-house'],
            ['Hero / Slides', '/admin/website/slides.php', 'fa-images'],
            ['Notices', '/admin/website/notices.php', 'fa-bullhorn'],
            ['Admission', '/admin/website/admission.php', 'fa-user-plus'],
            ['Courses', '/admin/website/courses.php', 'fa-book-open'],
            ['Results', '/admin/website/results.php', 'fa-trophy'],
            ['Gallery', '/admin/gallery/index.php', 'fa-photo-film'],
            ['Student Art', '/admin/student_art/index.php', 'fa-palette'],
            ['Reviews', '/admin/reviews/index.php', 'fa-star'],
            ['Contact', '/admin/website/contact.php', 'fa-address-card'],
            ['Social / WhatsApp', '/admin/website/social.php', 'fa-share-nodes'],
            ['App Download', '/admin/website/app.php', 'fa-brands fa-android'],
        ],
    ],
    'reports' => [
        'title' => 'Reports & Analytics',
        'icon' => 'fa-chart-pie',
        'tone' => 'teal',
        'items' => [
            ['Reports', '/admin/reports/index.php', 'fa-chart-pie'],
        ],
    ],
    'administration' => [
        'title' => 'Administration',
        'icon' => 'fa-gear',
        'tone' => 'slate',
        'items' => [
            ['Settings', '/admin/settings/index.php', 'fa-gear'],
            ['Admin Account', '/admin/account/index.php', 'fa-user-shield'],
        ],
    ],
];

/* =========================================================
   ACTIVE ROUTE: exact matches win; longest directory fallback.
   Duplicates use their primary category, not Website shortcuts.
========================================================= */
$pjmcSidebarPath = parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '';
$pjmcSidebarActiveGroup = '';
$pjmcSidebarActiveIndex = -1;
$pjmcSidebarBest = 0;
foreach ($pjmcSidebarGroups as $pjmcGroupId => $pjmcGroup) {
    foreach ($pjmcGroup['items'] as $pjmcIndex => $pjmcItem) {
        $pjmcRoute = $pjmcItem[1];
        $pjmcScore = 0;
        if ($pjmcSidebarPath === $pjmcRoute) {
    $pjmcScore = 10000 + strlen($pjmcRoute);

} elseif (
    $pjmcRoute === '/admin/status/status_manager.php'
    && strpos($pjmcSidebarPath, '/admin/status/') === 0
) {
    $pjmcScore = 10000;

} elseif (
    $pjmcRoute === '/admin/students/photo_storage.php'
    && $pjmcSidebarPath === '/admin/students/photo_history.php'
) {
    $pjmcScore = 10000;

} elseif (substr($pjmcRoute, -10) === '/index.php') {
    $pjmcPrefix = substr($pjmcRoute, 0, -9);

    if (strpos($pjmcSidebarPath, $pjmcPrefix) === 0) {
        $pjmcScore = strlen($pjmcPrefix);
    }
}
        if ($pjmcScore > $pjmcSidebarBest) {
            $pjmcSidebarBest = $pjmcScore;
            $pjmcSidebarActiveGroup = $pjmcGroupId;
            $pjmcSidebarActiveIndex = $pjmcIndex;
        }
    }
}
$pjmcSidebarDashboardActive = in_array($pjmcSidebarPath, ['/admin/dashboard.php', '/admin/', '/admin/index.php'], true);
?>

<!-- Existing IDs retained for compatibility with shared admin pages. -->
<button type="button" class="mobile-menu-btn" id="mobileMenuBtn"
        aria-controls="adminSidebar" aria-expanded="false" aria-label="Open menu">
    <i class="fa-solid fa-bars" aria-hidden="true"></i>
</button>
<div class="sidebar-overlay" id="sidebarOverlay" aria-hidden="true"></div>

<aside class="sidebar pjmc-glass-sidebar" id="adminSidebar" aria-label="PJMC admin sidebar">
    <header class="sidebar-logo">
        <a href="/admin/dashboard.php" title="PJMC ERP Dashboard">
            <span class="logo-icon"><i class="fa-solid fa-graduation-cap" aria-hidden="true"></i></span>
            <span class="logo-text">
                <span class="logo-title">PJMC Controller</span>
                <span class="logo-subtitle">Pawan Jha Mathematics Classes</span>
            </span>
        </a>
        <button type="button" class="pjmc-collapse-btn" id="pjmcSidebarCollapse" aria-label="Collapse sidebar" aria-expanded="true" title="Collapse sidebar">
            <i class="fa-solid fa-angles-left" aria-hidden="true"></i>
        </button>
        <button type="button" class="mobile-close-btn" id="mobileCloseBtn" aria-label="Close menu">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
    </header>

    <!-- Profile picture is shared with the new dashboard. -->
    <a class="pjmc-sidebar-profile" href="/admin/account/index.php" title="Admin Account">
        <span class="pjmc-sidebar-avatar">
            <span class="pjmc-sidebar-avatar-inner">
                <span class="pjmc-sidebar-initial"><?= $pjmcSidebarEscape($pjmcSidebarInitial) ?></span>
                <?php if ($pjmcSidebarPhotoUrl !== ''): ?>
                    <img src="<?= $pjmcSidebarEscape($pjmcSidebarPhotoUrl) ?>" alt="" width="52" height="52" id="pjmcSidebarProfileImage">
                <?php endif; ?>
            </span>
        </span>
        <span class="pjmc-sidebar-profile-text">
            <strong><?= $pjmcSidebarEscape($pjmcSidebarName) ?></strong>
            <small><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Administrator</small>
        </span>
    </a>

    <div class="pjmc-sidebar-search" id="pjmcSidebarSearchWrap" hidden>
        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
        <input type="search" id="pjmcSidebarSearch" placeholder="Search menu..." aria-label="Search admin menu" autocomplete="off">
    </div>

    <nav class="sidebar-nav" id="pjmcSidebarNav" aria-label="Admin navigation">
        <div class="nav-section-title">MAIN MENU</div>
        <a href="/admin/dashboard.php" class="nav-link pjmc-home-link<?= $pjmcSidebarDashboardActive ? ' active' : '' ?>"
           data-search="dashboard home" title="Dashboard" <?= $pjmcSidebarDashboardActive ? 'aria-current="page"' : '' ?>>
            <span class="nav-icon"><i class="fa-solid fa-gauge-high" aria-hidden="true"></i></span>
            <span class="nav-text">Dashboard</span>
        </a>

        <?php foreach ($pjmcSidebarGroups as $pjmcGroupId => $pjmcGroup): ?>
            <?php
            $pjmcGroupActive = $pjmcGroupId === $pjmcSidebarActiveGroup;
            $pjmcGroupPending = 0;
            foreach ($pjmcGroup['items'] as $pjmcItem) {
                $pjmcGroupPending += (int)($pjmcItem[3] ?? 0);
            }
            ?>
            <details class="pjmc-menu-group tone-<?= $pjmcSidebarEscape($pjmcGroup['tone']) ?><?= $pjmcGroupActive ? ' group-active' : '' ?>"
                     data-group="<?= $pjmcSidebarEscape($pjmcGroupId) ?>" <?= $pjmcGroupActive ? 'open' : '' ?>>
                <summary class="pjmc-group-summary" title="<?= $pjmcSidebarEscape($pjmcGroup['title']) ?>">
                    <span class="nav-icon"><i class="fa-solid <?= $pjmcSidebarEscape($pjmcGroup['icon']) ?>" aria-hidden="true"></i></span>
                    <span class="nav-text"><?= $pjmcSidebarEscape($pjmcGroup['title']) ?></span>
                    <?php if ($pjmcGroupPending > 0): ?>
                        <span class="pending-badge pjmc-group-badge"><?= $pjmcGroupPending ?></span>
                    <?php endif; ?>
                    <i class="fa-solid fa-chevron-down pjmc-chevron" aria-hidden="true"></i>
                </summary>
                <div class="pjmc-group-body">
                    <div class="pjmc-group-content">
                        <?php foreach ($pjmcGroup['items'] as $pjmcIndex => $pjmcItem): ?>
                            <?php $pjmcItemActive = $pjmcGroupActive && $pjmcIndex === $pjmcSidebarActiveIndex; ?>
                            <a href="<?= $pjmcSidebarEscape($pjmcItem[1]) ?>"
                               class="nav-link pjmc-sub-link<?= $pjmcItemActive ? ' active' : '' ?>"
                               data-search="<?= $pjmcSidebarEscape($pjmcItem[0] . ' ' . $pjmcItem[1]) ?>"
                               title="<?= $pjmcSidebarEscape($pjmcItem[0]) ?>" <?= $pjmcItemActive ? 'aria-current="page"' : '' ?>>
                                <span class="nav-icon">
                                    <i class="<?= $pjmcSidebarEscape(strpos($pjmcItem[2], 'fa-brands ') === 0 ? $pjmcItem[2] : 'fa-solid ' . $pjmcItem[2]) ?>" aria-hidden="true"></i>
                                </span>
                                <span class="nav-text"><?= $pjmcSidebarEscape($pjmcItem[0]) ?></span>
                                <?php if (($pjmcItem[3] ?? 0) > 0): ?>
                                    <span class="pending-badge"><?= (int)$pjmcItem[3] ?></span>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>

                        <?php if ($pjmcGroupId === 'students'): ?>
                            <!-- Existing Photo Storage details, nested under Students. -->
                            <details class="photo-storage-sidebar" data-search="photo storage history top students camera">
                                <summary class="photo-storage-title">
                                    <span><i class="fa-solid fa-camera-retro" aria-hidden="true"></i> Storage overview</span>
                                    <span class="photo-storage-total"><?= $pjmcSidebarPhotoTotal === null ? '—' : number_format($pjmcSidebarPhotoTotal) ?></span>
                                    <i class="fa-solid fa-chevron-down pjmc-chevron" aria-hidden="true"></i>
                                </summary>
                                <div class="photo-storage-meta">
                                    <span><i class="fa-solid fa-hard-drive" aria-hidden="true"></i>
                                        <?= $pjmcSidebarPhotoBytes === null ? 'Unavailable' : number_format($pjmcSidebarPhotoBytes / (1024 * 1024), 2) . ' MB' ?>
                                    </span>
                                    <a href="/admin/students/photo_storage.php">Manage</a>
                                </div>
                                <?php if (!empty($pjmcSidebarPhotoTop)): ?>
                                    <div class="photo-storage-list">
                                        <?php foreach ($pjmcSidebarPhotoTop as $pjmcPhotoStudent): ?>
                                            <a href="/admin/students/photo_history.php?student_id=<?= (int)$pjmcPhotoStudent['student_id'] ?>" class="photo-storage-row">
                                                <span class="photo-storage-name"><?= $pjmcSidebarEscape($pjmcPhotoStudent['student_name']) ?></span>
                                                <span class="photo-storage-count"><?= (int)$pjmcPhotoStudent['photo_count'] ?></span>
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="photo-storage-empty"><?= $pjmcSidebarPhotoTopAvailable ? 'अभी कोई पुरानी photo नहीं' : 'Photo history unavailable' ?></div>
                                <?php endif; ?>
                            </details>
                        <?php endif; ?>
                    </div>
                </div>
            </details>
        <?php endforeach; ?>
        <p id="pjmcSidebarNoResults" class="pjmc-no-results" hidden>No matching menu found.</p>
    </nav>

    <footer class="sidebar-footer">
        <a href="/admin/logout.php" class="logout-link" title="Logout">
            <span class="nav-icon"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i></span>
            <span class="nav-text">Logout</span>
        </a>
    </footer>
</aside>

<style id="pjmcPremiumSidebarStyle">
/* =========================================================
   Scoped glass theme — no global color variables overwritten
========================================================= */
:root {
    --sidebar-width: 270px;
}
body {
    overflow-x: hidden;
}
#adminSidebar {
    --sb-ink: #25334b;
    --sb-muted: #65748a;
    --sb-blue: #3468df;
    --sb-raised: 5px 6px 13px rgba(151,165,188,.25), -5px -5px 13px rgba(255,255,255,.92);
    --sb-inset: inset 3px 3px 8px rgba(155,169,190,.25), inset -4px -4px 9px rgba(255,255,255,.92);
    position: fixed;
    top: 0;
    left: 0;
    bottom: 0;
    width: var(--sidebar-width);
    z-index: 1050;
    display: flex;
    flex-direction: column;
    color: var(--sb-ink);
    background: radial-gradient(ellipse at 0% 0%, #fff 0%, transparent 45%),
                linear-gradient(150deg, #f1f5fa, #e3e8f1 62%, #eef2f8);
    border: 0;
    border-right: 1px solid rgba(255,255,255,.95);
    border-radius: 0 24px 24px 0;
    box-shadow: 9px 0 30px rgba(99,116,145,.18), inset -1px 0 0 rgba(255,255,255,.9);
    transition: width .28s cubic-bezier(.2,.8,.2,1);
    isolation: isolate;
    overflow: hidden;
    font-family: inherit;
    box-sizing: border-box;
}
#adminSidebar *, #adminSidebar *::before, #adminSidebar *::after {
    box-sizing: border-box;
}
#adminSidebar [hidden] {
    display: none !important;
}
#adminSidebar a {
    text-decoration: none;
}
#adminSidebar button, #adminSidebar summary, #adminSidebar a {
    -webkit-tap-highlight-color: transparent;
}
#adminSidebar button:focus-visible, #adminSidebar a:focus-visible,
#adminSidebar summary:focus-visible, #mobileMenuBtn:focus-visible {
    outline: 2px solid #3468df;
    outline-offset: 2px;
}
#adminSidebar .sidebar-logo {
    flex: 0 0 auto;
    min-height: 78px;
    display: flex;
    align-items: center;
    gap: 7px;
    padding: 13px 11px;
    background: transparent;
    border-bottom: 1px solid rgba(255,255,255,.9);
}
#adminSidebar .sidebar-logo > a {
    min-width: 0;
    flex: 1;
    display: flex;
    align-items: center;
    gap: 9px;
    color: var(--sb-ink);
}
#adminSidebar .logo-icon {
    width: 41px;
    height: 41px;
    flex: 0 0 41px;
    display: grid;
    place-items: center;
    color: #3468df;
    background: linear-gradient(145deg,#fff,#dce8ff);
    border: 1px solid white;
    border-radius: 14px;
    font-size: 20px;
    box-shadow: var(--sb-raised);
}
#adminSidebar .logo-text {
    display: block;
    min-width: 0;
    flex: 1;
}
#adminSidebar .logo-title {
    display: block;
    font-size: 17px;
    font-weight: 850;
    line-height: 1.15;
    white-space: nowrap;
}
#adminSidebar .logo-subtitle {
    display: block;
    font-size: 9px;
    line-height: 1.3;
    margin-top: 4px;
    color: var(--sb-muted);
    white-space: normal;
    overflow-wrap: anywhere;
}
#adminSidebar .pjmc-collapse-btn, #adminSidebar .mobile-close-btn {
    flex: 0 0 30px;
    width: 30px;
    height: 32px;
    display: grid;
    place-items: center;
    background: linear-gradient(145deg,#fff,#e4ebf6);
    color: #5274ad;
    border: 1px solid #fff;
    border-radius: 11px;
    font-size: 13px;
    box-shadow: var(--sb-raised);
    cursor: pointer;
    transition: transform .18s, box-shadow .18s;
}
#adminSidebar .mobile-close-btn {
    display: none;
}
#adminSidebar .pjmc-collapse-btn:active, #adminSidebar .mobile-close-btn:active {
    transform: scale(.93);
    box-shadow: var(--sb-inset);
}
#adminSidebar .pjmc-sidebar-profile {
    display: flex;
    flex: 0 0 auto;
    align-items: center;
    gap: 11px;
    min-width: 0;
    margin: 12px 12px 9px;
    padding: 10px;
    background: linear-gradient(135deg,rgba(255,255,255,.94),rgba(226,233,245,.76));
    border: 1px solid rgba(255,255,255,.98);
    border-radius: 20px;
    box-shadow: var(--sb-raised);
    color: var(--sb-ink);
    transition: transform .2s, box-shadow .2s;
}
#adminSidebar .pjmc-sidebar-profile:active {
    transform: scale(.98);
    box-shadow: var(--sb-inset);
}
#adminSidebar .pjmc-sidebar-avatar {
    position: relative;
    width: 54px;
    height: 54px;
    flex: 0 0 54px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    overflow: hidden;
    background: #e1e9fa;
    box-shadow: 0 4px 10px rgba(86,109,162,.22);
}
#adminSidebar .pjmc-sidebar-avatar::before {
    content: '';
    position: absolute;
    inset: -50%;
    background: conic-gradient(#4b83f5,#8b73ef,#eaa6d9,#73cfc9,#4b83f5);
    animation: pjmcSidebarRing 7s linear infinite;
}
@keyframes pjmcSidebarRing {
    to { transform: rotate(360deg); }
}
#adminSidebar .pjmc-sidebar-avatar-inner {
    position: absolute;
    inset: 3px;
    border: 2px solid white;
    border-radius: 50%;
    background: linear-gradient(145deg,#fff,#d5e3ff);
    overflow: hidden;
    display: grid;
    place-items: center;
    color: #3468df;
    font-size: 22px;
    font-weight: 800;
}
#adminSidebar .pjmc-sidebar-avatar img {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    border-radius: 50%;
}
#adminSidebar .pjmc-sidebar-profile-text {
    display: block;
    min-width: 0;
    flex: 1;
}
#adminSidebar .pjmc-sidebar-profile-text strong {
    display: block;
    font-size: 14px;
    font-weight: 800;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
#adminSidebar .pjmc-sidebar-profile-text small {
    display: block;
    margin-top: 3px;
    color: var(--sb-muted);
    font-size: 10px;
    white-space: nowrap;
}
#adminSidebar .pjmc-sidebar-profile-text i {
    color: #3468df;
}
#adminSidebar .pjmc-sidebar-search {
    flex: 0 0 auto;
    display: flex;
    align-items: center;
    min-width: 0;
    margin: 6px 12px 7px;
    padding: 0 11px;
    height: 40px;
    gap: 8px;
    border-radius: 13px;
    border: 1px solid rgba(255,255,255,.9);
    color: #5a7bb4;
    background: #e9eef5;
    box-shadow: var(--sb-inset);
}
#adminSidebar .pjmc-sidebar-search:focus-within {
    border-color: #8cb0fa;
}
#adminSidebar .pjmc-sidebar-search input {
    color: var(--sb-ink);
    width: 100%;
    min-width: 0;
    font-size: 12px;
    background: transparent;
    border: 0;
    outline: none;
}
#adminSidebar .pjmc-sidebar-search input::placeholder {
    color: #697b93;
}
#adminSidebar .sidebar-nav {
    flex: 1 1 0;
    min-height: 0;
    overflow-y: auto;
    overflow-x: hidden;
    overscroll-behavior: contain;
    padding: 3px 11px 18px;
    scrollbar-width: thin;
    scrollbar-color: #b7c5dc transparent;
}
#adminSidebar .sidebar-nav::-webkit-scrollbar { width: 4px; }
#adminSidebar .sidebar-nav::-webkit-scrollbar-thumb { background: #b7c5dc; border-radius: 10px; }
#adminSidebar .nav-section-title {
    padding: 10px 7px 7px;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.3px;
    color: #64748b;
}
#adminSidebar .nav-text {
    flex: 1;
    min-width: 0;
    font-size: 12px;
    font-weight: 650;
    line-height: 1.35;
    white-space: normal;
    overflow-wrap: anywhere;
}
#adminSidebar .nav-icon {
    width: 35px;
    height: 35px;
    flex: 0 0 35px;
    display: grid;
    place-items: center;
    border: 1px solid rgba(255,255,255,.95);
    border-radius: 11px;
    color: var(--tone, #3468df);
    background: linear-gradient(145deg, #fff, var(--tint,#dbe8ff));
    font-size: 15px;
    box-shadow: 3px 4px 7px rgba(110,132,165,.16), inset 0 1px 0 #fff;
    transition: transform .22s cubic-bezier(.2,.8,.2,1);
}
#adminSidebar .nav-link, #adminSidebar .pjmc-group-summary, #adminSidebar .logout-link {
    min-width: 0;
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 7px;
    margin: 0;
    border-radius: 13px;
    min-height: 48px;
    color: var(--sb-ink);
    background: transparent;
    border: 1px solid transparent;
    cursor: pointer;
    transition: transform .18s, background .2s, box-shadow .2s, border-color .2s;
}
#adminSidebar .pjmc-home-link, #adminSidebar .pjmc-menu-group {
    margin-bottom: 8px;
    background: linear-gradient(145deg,rgba(255,255,255,.91),rgba(232,238,247,.76));
    border: 1px solid rgba(255,255,255,.92);
    border-radius: 15px;
    box-shadow: 3px 4px 10px rgba(145,162,188,.22), -3px -3px 9px rgba(255,255,255,.85);
}
#adminSidebar .pjmc-menu-group {
    overflow: hidden;
    --tone: #3468df;
    --tint: #dce8ff;
}
#adminSidebar .tone-green { --tone:#12805b; --tint:#d8f3e7; }
#adminSidebar .tone-purple { --tone:#7853c8; --tint:#ece1ff; }
#adminSidebar .tone-orange { --tone:#bb651a; --tint:#ffecd7; }
#adminSidebar .tone-pink { --tone:#bd4b85; --tint:#fbe3f0; }
#adminSidebar .tone-cyan { --tone:#117d98; --tint:#d9f1fa; }
#adminSidebar .tone-indigo { --tone:#535ad0; --tint:#e4e7ff; }
#adminSidebar .tone-teal { --tone:#147d79; --tint:#d6f3ee; }
#adminSidebar .tone-slate { --tone:#586b83; --tint:#e0e7ef; }
#adminSidebar summary {
    list-style: none;
}
#adminSidebar summary::-webkit-details-marker {
    display: none;
}
#adminSidebar .pjmc-group-summary {
    position: relative;
    min-height: 50px;
}
#adminSidebar .pjmc-chevron {
    font-size: 10px;
    color: #6b7d96;
    transition: transform .23s ease;
    flex: 0 0 auto;
}
#adminSidebar details[open] > summary > .pjmc-chevron {
    transform: rotate(180deg);
}
#adminSidebar .group-active > .pjmc-group-summary {
    background: linear-gradient(135deg,#e3edff,#f0f5ff);
    color: #2256bd;
}
#adminSidebar .pjmc-group-body {
    overflow: hidden;
}
#adminSidebar .pjmc-group-content {
    padding: 4px 7px 8px;
    border-top: 1px solid rgba(255,255,255,.95);
}
#adminSidebar .pjmc-sub-link {
    margin: 3px 0;
    padding: 5px 6px;
    gap: 8px;
    min-height: 43px;
    border-radius: 11px;
    color: #42536c;
}
#adminSidebar .pjmc-sub-link .nav-icon {
    width: 29px;
    height: 29px;
    flex: 0 0 29px;
    font-size: 12px;
    border-radius: 9px;
}
#adminSidebar .pjmc-sub-link .nav-text {
    font-size: 12px;
}
#adminSidebar .nav-link.active {
    color: #1e51b5;
    background: linear-gradient(135deg,#d3e3ff,#eef4ff);
    border-color: rgba(255,255,255,.95);
    box-shadow: var(--sb-inset);
}
#adminSidebar .nav-link.active .nav-icon {
    color: #fff;
    background: linear-gradient(145deg,#77a4ff,#3468df);
    box-shadow: 0 4px 9px rgba(52,104,223,.24);
}
#adminSidebar .pending-badge {
    min-width: 20px;
    min-height: 20px;
    padding: 2px 5px;
    flex: 0 0 auto;
    display: grid;
    place-items: center;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 800;
    color: #fff;
    background: linear-gradient(145deg,#f77a83,#d93a50);
    box-shadow: 0 3px 7px rgba(217,58,80,.22);
}
#adminSidebar .pjmc-group-badge {
    animation: pjmcSidebarBadge 3s ease-in-out 2;
}
@keyframes pjmcSidebarBadge {
    50% { transform: scale(1.12); }
}
#adminSidebar .nav-link:active, #adminSidebar .pjmc-group-summary:active,
#adminSidebar .logout-link:active {
    transform: scale(.98);
    box-shadow: var(--sb-inset);
}
@media (hover:hover) {
    #adminSidebar .nav-link:hover, #adminSidebar .pjmc-group-summary:hover {
        color: #2359c0;
        background: rgba(255,255,255,.72);
        border-color: rgba(255,255,255,.95);
    }
    #adminSidebar .nav-link:hover .nav-icon,
    #adminSidebar .pjmc-group-summary:hover .nav-icon {
        transform: translateY(-2px) scale(1.04);
    }
}
/* Photo storage: retains actual count, MB and top five shortcuts. */
#adminSidebar .photo-storage-sidebar {
    margin: 6px 0 0;
    padding: 7px;
    border: 1px solid rgba(255,255,255,.92);
    border-radius: 13px;
    background: linear-gradient(145deg,#e6eefb,#f6f8fc);
    box-shadow: var(--sb-inset);
}
#adminSidebar .photo-storage-title {
    display: flex;
    align-items: center;
    gap: 5px;
    color: #375b9a;
    font-size: 10px;
    font-weight: 800;
    cursor: pointer;
    min-height: 29px;
}
#adminSidebar .photo-storage-title > span:first-child {
    flex: 1;
}
#adminSidebar .photo-storage-total, #adminSidebar .photo-storage-count {
    color: #2b59b8;
    border-radius: 9px;
    background: #dce8ff;
    padding: 3px 6px;
    font-size: 10px;
    font-weight: 800;
}
#adminSidebar .photo-storage-meta {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 5px;
    margin-top: 8px;
    font-size: 10px;
    color: var(--sb-muted);
}
#adminSidebar .photo-storage-meta a {
    color: #2256bd;
    font-weight: 800;
}
#adminSidebar .photo-storage-list {
    display: grid;
    gap: 4px;
    margin-top: 8px;
}
#adminSidebar .photo-storage-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 6px;
    min-height: 32px;
    padding: 5px;
    border-radius: 8px;
    color: #43546e;
    background: rgba(255,255,255,.68);
}
#adminSidebar .photo-storage-row:hover { color: #2256bd; background: white; }
#adminSidebar .photo-storage-name {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 10px;
}
#adminSidebar .photo-storage-empty, #adminSidebar .pjmc-no-results {
    text-align: center;
    color: var(--sb-muted);
    font-size: 11px;
    padding: 10px 3px;
    margin: 0;
}
#adminSidebar .sidebar-footer {
    flex: 0 0 auto;
    padding: 9px 12px max(11px,env(safe-area-inset-bottom));
    border-top: 1px solid rgba(255,255,255,.95);
    background: rgba(236,241,249,.96);
}
#adminSidebar .logout-link {
    color: #b32d40;
    background: linear-gradient(145deg,#fff5f5,#f9e2e7);
    border-color: rgba(255,255,255,.95);
    box-shadow: var(--sb-raised);
}
#adminSidebar .logout-link .nav-icon {
    --tone: #c7374b;
    --tint: #fbdce1;
}
#adminSidebar .logout-link:hover { color: #9f2134; }
/* Keep existing main-content contract and mobile menu IDs. */
.main-content {
    margin-left: var(--sidebar-width);
    min-width: 0;
    min-height: 100vh;
}
#mobileMenuBtn {
    display: none;
    position: fixed;
    top: 12px;
    left: 12px;
    z-index: 1040;
    width: 44px;
    height: 44px;
    border-radius: 15px;
    border: 1px solid white;
    background: linear-gradient(145deg,#fff,#dbe7fc);
    color: #3468df;
    box-shadow: 4px 5px 14px rgba(111,135,176,.28), -3px -3px 10px rgba(255,255,255,.9);
    font-size: 18px;
    transition: transform .18s;
    cursor: pointer;
}
#mobileMenuBtn:active { transform: scale(.92); }
#sidebarOverlay { display: none; }
@media (min-width:769px) {
    body.pjmc-sidebar-collapsed { --sidebar-width: 78px; }
    body.pjmc-sidebar-collapsed .main-content { margin-left: 78px !important; }
    body.pjmc-sidebar-collapsed #adminSidebar .sidebar-logo {
        flex-direction: column;
        padding: 10px 5px;
    }
    body.pjmc-sidebar-collapsed #adminSidebar .logo-text,
    body.pjmc-sidebar-collapsed #adminSidebar .pjmc-sidebar-profile-text,
    body.pjmc-sidebar-collapsed #adminSidebar .pjmc-sidebar-search,
    body.pjmc-sidebar-collapsed #adminSidebar .nav-section-title,
    body.pjmc-sidebar-collapsed #adminSidebar .nav-text,
    body.pjmc-sidebar-collapsed #adminSidebar .pjmc-chevron,
    body.pjmc-sidebar-collapsed #adminSidebar .pjmc-group-body,
    body.pjmc-sidebar-collapsed #adminSidebar .pjmc-no-results {
        display: none !important;
    }
    body.pjmc-sidebar-collapsed #adminSidebar .pjmc-sidebar-profile {
        margin: 9px 9px;
        padding: 3px;
        justify-content: center;
    }
    body.pjmc-sidebar-collapsed #adminSidebar .pjmc-sidebar-avatar {
        width: 45px;
        height: 45px;
        flex-basis: 45px;
    }
    body.pjmc-sidebar-collapsed #adminSidebar .sidebar-nav { padding: 7px 9px 13px; }
    body.pjmc-sidebar-collapsed #adminSidebar .pjmc-group-summary,
    body.pjmc-sidebar-collapsed #adminSidebar .pjmc-home-link,
    body.pjmc-sidebar-collapsed #adminSidebar .logout-link {
        justify-content: center;
        padding: 5px;
    }
    body.pjmc-sidebar-collapsed #adminSidebar .pjmc-group-badge {
        position: absolute;
        right: 2px;
        top: 2px;
        min-width: 15px;
        min-height: 15px;
        font-size: 8px;
        padding: 1px 3px;
    }
}
@media (max-width:768px) {
    body.menu-open { overflow: hidden; }
    #adminSidebar {
        width: min(88vw, 320px);
        transform: translateX(-105%);
        visibility: hidden;
        transition: transform .32s cubic-bezier(.2,.8,.2,1), visibility .32s;
        box-shadow: 12px 0 42px rgba(48,70,110,.23);
    }
    #adminSidebar.show {
        transform: translateX(0);
        visibility: visible;
    }
    #adminSidebar .pjmc-collapse-btn { display: none; }
    #adminSidebar .mobile-close-btn { display: grid; }
    #adminSidebar .pjmc-sidebar-profile { padding: 9px; }
    #adminSidebar .pjmc-group-summary { min-height: 52px; }
    #adminSidebar .pjmc-sub-link { min-height: 44px; }
    #mobileMenuBtn { display: grid; place-items: center; }
    #sidebarOverlay {
        display: block;
        position: fixed;
        inset: 0;
        z-index: 1049;
        background: rgba(35,52,81,.32);
        -webkit-backdrop-filter: blur(5px);
        backdrop-filter: blur(5px);
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
        transition: opacity .28s, visibility .28s;
    }
    #sidebarOverlay.show {
        opacity: 1;
        visibility: visible;
        pointer-events: auto;
    }
    .main-content { margin-left: 0 !important; width: 100%; }
}
@media (max-height:520px) {
    #adminSidebar .sidebar-logo { min-height: 57px; padding-block: 5px; }
    #adminSidebar .pjmc-sidebar-profile { margin-block: 5px; padding-block: 4px; }
    #adminSidebar .pjmc-sidebar-avatar { width: 39px; height: 39px; flex-basis: 39px; }
    #adminSidebar .pjmc-sidebar-search { margin-block: 4px; height: 35px; }
}
@media (prefers-reduced-motion:reduce) {
    #adminSidebar, #adminSidebar *, #adminSidebar *::before, #adminSidebar *::after,
    #mobileMenuBtn, #sidebarOverlay {
        animation: none !important;
        transition: none !important;
        scroll-behavior: auto !important;
    }
}
</style>

<script id="pjmcPremiumSidebarScript">
(function () {
    'use strict';
    function initSidebar() {
        const sidebar = document.getElementById('adminSidebar');
        const overlay = document.getElementById('sidebarOverlay');
        const menuBtn = document.getElementById('mobileMenuBtn');
        const closeBtn = document.getElementById('mobileCloseBtn');
        const collapseBtn = document.getElementById('pjmcSidebarCollapse');
        const nav = document.getElementById('pjmcSidebarNav');
        const search = document.getElementById('pjmcSidebarSearch');
        const searchWrap = document.getElementById('pjmcSidebarSearchWrap');
        const noResults = document.getElementById('pjmcSidebarNoResults');
        const home = sidebar && sidebar.querySelector('.pjmc-home-link');
        if (!sidebar || !overlay || !menuBtn || !closeBtn || !collapseBtn || !nav || !search || !home) return;
        if (sidebar.dataset.initialized) return;
        sidebar.dataset.initialized = '1';

        const groups = Array.from(sidebar.querySelectorAll('.pjmc-menu-group'));
        const storage = sidebar.querySelector('.photo-storage-sidebar');
        const photo = document.getElementById('pjmcSidebarProfileImage');
        const mobile = window.matchMedia('(max-width:768px)');
        const reduce = window.matchMedia('(prefers-reduced-motion:reduce)');
        const stateKey = 'pjmc-admin-sidebar-groups-v1';
        const collapseKey = 'pjmc-admin-sidebar-collapsed-v1';
        const animations = new WeakMap();
        let searchSnapshot = null;
        let mobileOpen = false;
        let desktopCollapsed = false;
        let focusBeforeOpen = null;

        function readState(key) {
            try { return sessionStorage.getItem(key); } catch (_) { return null; }
        }
        function writeState(key, value) {
            try { sessionStorage.setItem(key, value); } catch (_) { /* private browsing */ }
        }
        function rememberGroups() {
            if (searchSnapshot !== null) return;
            writeState(stateKey, JSON.stringify(groups.filter(g => g.open).map(g => g.dataset.group)));
        }
        function cancelAnimation(group) {
            const previous = animations.get(group);
            if (previous) {
                previous.cancel();
                animations.delete(group);
            }
        }
        function changeGroup(group, open, animate) {
            cancelAnimation(group);
            const body = group.querySelector('.pjmc-group-body');
            if (!body || !animate || reduce.matches || typeof body.animate !== 'function') {
                group.open = open;
                rememberGroups();
                return;
            }
            if (open) {
                group.open = true;
                const anim = body.animate([
                    {height: '0px', opacity: 0},
                    {height: body.scrollHeight + 'px', opacity: 1}
                ], {duration: 240, easing: 'cubic-bezier(.2,.8,.2,1)'});
                animations.set(group, anim);
                anim.onfinish = function () {
                    if (animations.get(group) === anim) animations.delete(group);
                };
                rememberGroups();
            } else if (group.open) {
                const anim = body.animate([
                    {height: body.getBoundingClientRect().height + 'px', opacity: 1},
                    {height: '0px', opacity: 0}
                ], {duration: 190, easing: 'ease-in-out'});
                animations.set(group, anim);
                anim.onfinish = function () {
                    if (animations.get(group) !== anim) return;
                    group.open = false;
                    animations.delete(group);
                    rememberGroups();
                };
            }
        }

        function setDesktopCollapsed(value, persist) {
            desktopCollapsed = Boolean(value);
            document.body.classList.toggle('pjmc-sidebar-collapsed', desktopCollapsed);
            collapseBtn.setAttribute('aria-expanded', String(!desktopCollapsed));
            collapseBtn.setAttribute('aria-label', desktopCollapsed ? 'Expand sidebar' : 'Collapse sidebar');
            collapseBtn.title = desktopCollapsed ? 'Expand sidebar' : 'Collapse sidebar';
            const icon = collapseBtn.querySelector('i');
            if (icon) {
                icon.classList.toggle('fa-angles-right', desktopCollapsed);
                icon.classList.toggle('fa-angles-left', !desktopCollapsed);
            }
            if (persist) writeState(collapseKey, desktopCollapsed ? '1' : '0');
        }
        function openSidebar() {
            if (!mobile.matches) return;
            focusBeforeOpen = document.activeElement;
            mobileOpen = true;
            sidebar.classList.add('show');
            overlay.classList.add('show');
            document.body.classList.add('menu-open');
            sidebar.removeAttribute('inert');
            sidebar.setAttribute('role', 'dialog');
            sidebar.setAttribute('aria-modal', 'true');
            menuBtn.setAttribute('aria-expanded', 'true');
            menuBtn.setAttribute('aria-label', 'Close menu');
            closeBtn.focus({preventScroll: true});
        }
        function closeSidebar(restoreFocus) {
            const wasOpen = mobileOpen;
            mobileOpen = false;
            sidebar.classList.remove('show');
            overlay.classList.remove('show');
            document.body.classList.remove('menu-open');
            sidebar.removeAttribute('role');
            sidebar.removeAttribute('aria-modal');
            menuBtn.setAttribute('aria-expanded', 'false');
            menuBtn.setAttribute('aria-label', 'Open menu');
            if (mobile.matches) {
                if (restoreFocus && wasOpen) {
                    const target = focusBeforeOpen && focusBeforeOpen.isConnected ? focusBeforeOpen : menuBtn;
                    target.focus({preventScroll: true});
                }
                sidebar.setAttribute('inert', '');
            } else {
                sidebar.removeAttribute('inert');
            }
        }
        menuBtn.addEventListener('click', function () {
            if (mobileOpen) closeSidebar(true); else openSidebar();
        });
        closeBtn.addEventListener('click', function () { closeSidebar(true); });
        overlay.addEventListener('click', function () { closeSidebar(true); });
        collapseBtn.addEventListener('click', function () {
            if (!desktopCollapsed && search.value) {
                search.value = '';
                filterMenu();
            }
            setDesktopCollapsed(!desktopCollapsed, true);
        });
        function syncViewport() { closeSidebar(false); }
        if (mobile.addEventListener) mobile.addEventListener('change', syncViewport);
        else if (mobile.addListener) mobile.addListener(syncViewport);
        syncViewport();
        sidebar.addEventListener('click', function (event) {
            if (event.target.closest('a[href]') && mobile.matches) closeSidebar(false);
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && mobileOpen) {
                event.preventDefault();
                closeSidebar(true);
            }
            if (event.key !== 'Tab' || !mobileOpen) return;
            const focusable = Array.from(sidebar.querySelectorAll('a[href], button, input, summary'))
                .filter(el => !el.disabled && el.getClientRects().length && getComputedStyle(el).visibility !== 'hidden');
            if (!focusable.length) return;
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (event.shiftKey && (document.activeElement === first || !sidebar.contains(document.activeElement))) {
                event.preventDefault(); last.focus();
            } else if (!event.shiftKey && (document.activeElement === last || !sidebar.contains(document.activeElement))) {
                event.preventDefault(); first.focus();
            }
        });

        // Restore the previous categories; always reveal the current page.
        try {
            const saved = JSON.parse(readState(stateKey) || 'null');
            if (Array.isArray(saved)) {
                groups.forEach(g => { g.open = saved.includes(g.dataset.group) || g.classList.contains('group-active'); });
            }
        } catch (_) { /* server-selected active group is the fallback */ }
        setDesktopCollapsed(readState(collapseKey) === '1', false);
        groups.forEach(function (group) {
            const summary = group.querySelector('.pjmc-group-summary');
            summary.addEventListener('click', function (event) {
                event.preventDefault();
                if (desktopCollapsed && !mobile.matches) {
                    setDesktopCollapsed(false, true);
                    changeGroup(group, true, true);
                } else {
                    changeGroup(group, !group.open, true);
                }
            });
        });

        // Menu search runs locally, no extra database queries or network requests.
        function filterMenu() {
            const term = search.value.trim().toLowerCase();
            if (term && searchSnapshot === null) {
                searchSnapshot = groups.map(g => g.open);
            }
            let matches = 0;
            home.hidden = Boolean(term && !home.dataset.search.includes(term));
            if (!home.hidden) matches++;
            groups.forEach(function (group, index) {
                cancelAnimation(group);
                const summary = group.querySelector('.pjmc-group-summary');
                const categoryMatch = Boolean(term && summary.textContent.toLowerCase().includes(term));
                let groupMatches = 0;
                group.querySelectorAll('.pjmc-sub-link, .photo-storage-sidebar').forEach(function (item) {
                    const itemMatches = !term || categoryMatch || (item.dataset.search || '').toLowerCase().includes(term);
                    item.hidden = !itemMatches;
                    if (itemMatches) groupMatches++;
                });
                group.hidden = groupMatches === 0;
                if (term) group.open = groupMatches > 0;
                else if (searchSnapshot !== null) group.open = searchSnapshot[index];
                matches += groupMatches;
            });
            noResults.hidden = matches > 0;
            if (!term && searchSnapshot !== null) {
                searchSnapshot = null;
                rememberGroups();
            }
        }
        searchWrap.hidden = false;
        search.addEventListener('input', filterMenu);
        search.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && search.value) {
                event.stopPropagation();
                search.value = '';
                filterMenu();
            }
        });
        if (photo) {
            function hideBrokenPhoto() { photo.hidden = true; }
            photo.addEventListener('error', hideBrokenPhoto);
            if (photo.complete && !photo.naturalWidth) hideBrokenPhoto();
        }
        // Keep the active item visible without scrolling the dashboard itself.
        const current = nav.querySelector('[aria-current="page"]');
        if (current && current.getClientRects().length) {
            const navRect = nav.getBoundingClientRect();
            const currentRect = current.getBoundingClientRect();
            if (currentRect.bottom > navRect.bottom || currentRect.top < navRect.top) {
                nav.scrollTop += currentRect.top - navRect.top - 10;
            }
        }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initSidebar);
    else initSidebar();
})();
</script>
