<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

/* =========================================================
   PJMC ERP - STUDENT SUVICHAR MANAGEMENT
   Admin can view, approve, reject and delete submissions.
   ========================================================= */

if (session_status() === PHP_SESSION_NONE) {
    /* Match the currently working admin login session. */
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

require_once('../../config.php');
date_default_timezone_set('Asia/Kolkata');

try {
    $conn->exec("SET time_zone = '+05:30'");
} catch (Throwable $e) {
    error_log('Suvichar Admin Timezone Error: ' . $e->getMessage());
}

if (!isset($_SESSION['suvichar_admin_csrf'])) {
    $_SESSION['suvichar_admin_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['suvichar_admin_csrf'];

/* ---------------------------------------------------------
   Ensure student submissions table exists.
   --------------------------------------------------------- */
try {
    $conn->exec("
        CREATE TABLE IF NOT EXISTS student_quote_submissions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            student_id INT NOT NULL,
            student_name VARCHAR(255) NOT NULL DEFAULT '',
            quote_text TEXT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'Pending',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            approved_at DATETIME NULL DEFAULT NULL,
            approved_by VARCHAR(255) NULL DEFAULT NULL,
            display_date DATE NULL DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_sqs_status (status),
            KEY idx_sqs_student (student_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
} catch (Throwable $e) {
    die('Student Suvichar table error.');
}

/* ---------------------------------------------------------
   Add queue date to an existing table.
   Safe to run repeatedly.
   --------------------------------------------------------- */
try {
    $conn->exec("ALTER TABLE student_quote_submissions ADD COLUMN display_date DATE NULL DEFAULT NULL AFTER approved_by");
} catch (Throwable $e) {
    /* Column already exists or host does not allow this statement. */
}

/* ---------------------------------------------------------
   Existing Approved records without display_date are intentionally
   not re-scheduled. Only newly approved requests enter the queue.
   --------------------------------------------------------- */

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function redirectBack(): never
{
    header('Location: index.php');
    exit;
}

/* ---------------------------------------------------------
   Actions: Approve / Reject / Delete
   --------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedCsrf = (string)($_POST['csrf'] ?? '');
    if (!hash_equals($csrf, $postedCsrf)) {
        $_SESSION['suvichar_admin_flash'] = ['type' => 'danger', 'text' => 'Security verification failed.'];
        redirectBack();
    }

    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    $adminName = trim((string)($_SESSION['admin_name'] ?? 'Admin'));

    if ($id <= 0) {
        $_SESSION['suvichar_admin_flash'] = ['type' => 'danger', 'text' => 'Invalid Suvichar ID.'];
        redirectBack();
    }

    try {
        if ($action === 'approve') {
            /*
             * Approval order becomes the Student Suvichar queue order.
             * The first approval gets the next available Suvichar day;
             * every following approval gets the day after the last queued one.
             */
            $suvicharNow = time();
            $suvicharBoundary = strtotime(date('Y-m-d') . ' 05:00:00');
            if ($suvicharNow < $suvicharBoundary) {
                $suvicharBaseDate = date('Y-m-d', strtotime('-1 day'));
            } else {
                $suvicharBaseDate = date('Y-m-d');
            }

            $nextDisplayDate = date(
                'Y-m-d',
                strtotime('+1 day', strtotime($suvicharBaseDate))
            );

            $maxQueuedDateStmt = $conn->query("
                SELECT MAX(display_date)
                FROM student_quote_submissions
                WHERE TRIM(LOWER(status))='approved'
                  AND display_date IS NOT NULL
            ");
            $maxQueuedDate = $maxQueuedDateStmt->fetchColumn();

            if ($maxQueuedDate) {
                $candidateDate = date(
                    'Y-m-d',
                    strtotime($maxQueuedDate . ' +1 day')
                );

                if ($candidateDate > $nextDisplayDate) {
                    $nextDisplayDate = $candidateDate;
                }
            }

            $stmt = $conn->prepare("
                UPDATE student_quote_submissions
                SET status='Approved',
                    approved_at=NOW(),
                    approved_by=?,
                    display_date=?
                WHERE id=?
                  AND TRIM(LOWER(status))='pending'
                LIMIT 1
            ");
            $stmt->execute([$adminName, $nextDisplayDate, $id]);
            $_SESSION['suvichar_admin_flash'] = [
                'type' => 'success',
                'text' => 'सुविचार Approved कर दिया गया है। यह ' . date('d M Y', strtotime($nextDisplayDate)) . ' को दिखेगा।'
            ];
        } elseif ($action === 'reject') {
            $stmt = $conn->prepare("
                UPDATE student_quote_submissions
                SET status='Rejected', approved_at=NULL, approved_by=?, display_date=NULL
                WHERE id=?
                LIMIT 1
            ");
            $stmt->execute([$adminName, $id]);
            $_SESSION['suvichar_admin_flash'] = ['type' => 'warning', 'text' => 'सुविचार Rejected कर दिया गया है।'];
        } elseif ($action === 'delete') {
            $stmt = $conn->prepare("DELETE FROM student_quote_submissions WHERE id=? LIMIT 1");
            $stmt->execute([$id]);
            $_SESSION['suvichar_admin_flash'] = ['type' => 'success', 'text' => 'सुविचार delete कर दिया गया है।'];
        } else {
            $_SESSION['suvichar_admin_flash'] = ['type' => 'danger', 'text' => 'Invalid action.'];
        }
    } catch (Throwable $e) {
        error_log('Suvichar Admin Action Error: ' . $e->getMessage());
        $_SESSION['suvichar_admin_flash'] = ['type' => 'danger', 'text' => 'Action पूरा नहीं हो सका।'];
    }

    redirectBack();
}

/* ---------------------------------------------------------
   Filter
   --------------------------------------------------------- */
$filter = $_GET['status'] ?? 'Pending';
$allowedFilters = ['Pending', 'Approved', 'Rejected', 'All'];
if (!in_array($filter, $allowedFilters, true)) {
    $filter = 'Pending';
}

try {
    $suvicharPendingCount = (int)$conn->query("SELECT COUNT(*) FROM student_quote_submissions WHERE TRIM(LOWER(status))='pending'")->fetchColumn();
    $suvicharApprovedCount = (int)$conn->query("SELECT COUNT(*) FROM student_quote_submissions WHERE TRIM(LOWER(status))='approved'")->fetchColumn();
    $suvicharRejectedCount = (int)$conn->query("SELECT COUNT(*) FROM student_quote_submissions WHERE TRIM(LOWER(status))='rejected'")->fetchColumn();
    $suvicharTotalCount = $suvicharPendingCount + $suvicharApprovedCount + $suvicharRejectedCount;

    if ($filter === 'All') {
        $stmt = $conn->query("
            SELECT id, student_id, student_name, quote_text, status, created_at, approved_at, approved_by, display_date
            FROM student_quote_submissions
            ORDER BY id DESC
        ");
    } else {
        $stmt = $conn->prepare("
            SELECT id, student_id, student_name, quote_text, status, created_at, approved_at, approved_by, display_date
            FROM student_quote_submissions
            WHERE TRIM(LOWER(status)) = LOWER(?)
            ORDER BY id DESC
        ");
        $stmt->execute([$filter]);
    }

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Suvichar Admin Read Error: ' . $e->getMessage());
    $suvicharPendingCount = $suvicharApprovedCount = $suvicharRejectedCount = $suvicharTotalCount = 0;
    $rows = [];
}

$flash = $_SESSION['suvichar_admin_flash'] ?? null;
unset($_SESSION['suvichar_admin_flash']);
?>
<!doctype html>
<html lang="hi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Student Suvichar • PJMC Admin</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<style>
*{box-sizing:border-box}
body{margin:0;background:#f4f7fb;color:#263244;font-family:'Segoe UI',Roboto,Arial,sans-serif}
.main-content{min-height:100vh}
.page-wrap{padding:24px 22px 60px}
.page-title{font-size:28px;font-weight:800;margin:0;color:#1d2939}
.page-subtitle{color:#7b8798;margin-top:5px;font-size:14px}
.stat-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin:22px 0}
.stat{background:#fff;border-radius:18px;padding:18px;box-shadow:0 8px 24px rgba(17,24,39,.07);border:1px solid #e8edf4}
.stat-label{font-size:12px;font-weight:700;color:#7b8798;text-transform:uppercase;letter-spacing:.5px}
.stat-value{font-size:28px;font-weight:800;margin-top:5px;color:#1f2937}
.card-wrap{background:#fff;border:1px solid #e8edf4;border-radius:20px;box-shadow:0 8px 28px rgba(17,24,39,.06);overflow:hidden}
.toolbar{padding:16px 18px;border-bottom:1px solid #edf1f6;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
.filter-links{display:flex;gap:8px;flex-wrap:wrap}
.filter-link{display:inline-flex;align-items:center;gap:7px;padding:9px 13px;border-radius:12px;text-decoration:none;font-size:13px;font-weight:700;background:#f4f6fa;color:#596579}
.filter-link.active{background:#1f5eff;color:#fff}
.badge-count{font-size:11px;padding:2px 7px;border-radius:99px;background:rgba(255,255,255,.22)}
.filter-link:not(.active) .badge-count{background:#e6ebf3;color:#556275}
.table-wrap{overflow:auto}
table{min-width:980px;margin:0}
th{font-size:12px;text-transform:uppercase;letter-spacing:.4px;color:#718096;background:#f8fafc!important;white-space:nowrap}
td{vertical-align:top;font-size:13px;color:#334155}
.quote-cell{min-width:380px;max-width:640px;white-space:pre-wrap;line-height:1.55}
.student-name{font-weight:800;color:#1f2937}
.student-meta{font-size:11px;color:#8a96a8;margin-top:3px}
.status-pill{display:inline-flex;padding:5px 10px;border-radius:99px;font-size:11px;font-weight:800}
.status-pending{background:#fff3cd;color:#9a6700}
.status-approved{background:#dff5e7;color:#257a43}
.status-rejected{background:#fde2e4;color:#b4232f}
.actions{display:flex;gap:6px;flex-wrap:wrap}
.actions form{margin:0}
.actions .btn{border-radius:10px;font-size:12px;font-weight:700}
.empty{padding:60px 20px;text-align:center;color:#8895a7}
.empty i{font-size:40px;margin-bottom:10px}
@media(max-width:900px){.stat-grid{grid-template-columns:repeat(2,1fr)}}
@media(max-width:600px){.page-wrap{padding:16px 12px 40px}.page-title{font-size:22px}.stat-grid{grid-template-columns:1fr 1fr;gap:10px}.stat{padding:14px}.stat-value{font-size:23px}.toolbar{align-items:stretch}.filter-links{width:100%}.filter-link{flex:1;justify-content:center}}
</style>
</head>
<body>

<?php include('../includes/sidebar.php'); ?>
<div class="main-content">
<?php include('../includes/topbar.php'); ?>
<div class="page-wrap">

    <div>
        <h1 class="page-title"><i class="fa-solid fa-lightbulb me-2"></i>Student Suvichar</h1>
        <div class="page-subtitle">Students द्वारा भेजे गए सुविचार यहाँ review, approve या reject करें।</div>
    </div>

    <?php if ($flash): ?>
        <div class="alert alert-<?php echo h($flash['type']); ?> alert-dismissible fade show mt-3" role="alert">
            <?php echo h($flash['text']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="stat-grid">
        <div class="stat"><div class="stat-label">Pending</div><div class="stat-value"><?php echo $suvicharPendingCount; ?></div></div>
        <div class="stat"><div class="stat-label">Approved</div><div class="stat-value"><?php echo $suvicharApprovedCount; ?></div></div>
        <div class="stat"><div class="stat-label">Rejected</div><div class="stat-value"><?php echo $suvicharRejectedCount; ?></div></div>
        <div class="stat"><div class="stat-label">Total</div><div class="stat-value"><?php echo $suvicharTotalCount; ?></div></div>
    </div>

    <div class="card-wrap">
        <div class="toolbar">
            <div class="fw-bold">Submissions</div>
            <div class="filter-links">
                <a class="filter-link <?php echo $filter==='Pending'?'active':''; ?>" href="?status=Pending">Pending <span class="badge-count"><?php echo $suvicharPendingCount; ?></span></a>
                <a class="filter-link <?php echo $filter==='Approved'?'active':''; ?>" href="?status=Approved">Approved <span class="badge-count"><?php echo $suvicharApprovedCount; ?></span></a>
                <a class="filter-link <?php echo $filter==='Rejected'?'active':''; ?>" href="?status=Rejected">Rejected <span class="badge-count"><?php echo $suvicharRejectedCount; ?></span></a>
                <a class="filter-link <?php echo $filter==='All'?'active':''; ?>" href="?status=All">All <span class="badge-count"><?php echo $suvicharTotalCount; ?></span></a>
            </div>
        </div>

        <?php if (!$rows): ?>
            <div class="empty">
                <div><i class="fa-regular fa-face-smile"></i></div>
                <div class="fw-bold">इस section में कोई सुविचार नहीं मिला।</div>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                    <tr>
                        <th>ID</th>
                        <th>Student</th>
                        <th>सुविचार</th>
                        <th>Status</th>
                        <th>Submitted</th>
                        <th>Approval</th>
                        <th>Show Date</th>
                        <th>Action</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $status = (string)$row['status'];
                        $statusClass = $status === 'Approved' ? 'status-approved' : ($status === 'Rejected' ? 'status-rejected' : 'status-pending');
                        ?>
                        <tr>
                            <td><strong>#<?php echo (int)$row['id']; ?></strong></td>
                            <td>
                                <div class="student-name"><?php echo h($row['student_name']); ?></div>
                                <div class="student-meta">Student ID: <?php echo (int)$row['student_id']; ?></div>
                            </td>
                            <td class="quote-cell"><?php echo h($row['quote_text']); ?></td>
                            <td><span class="status-pill <?php echo $statusClass; ?>"><?php echo h($status); ?></span></td>
                            <td><?php echo h(date('d M Y, h:i A', strtotime($row['created_at']))); ?></td>
                            <td>
                                <?php if (!empty($row['approved_at'])): ?>
                                    <div><?php echo h(date('d M Y, h:i A', strtotime($row['approved_at']))); ?></div>
                                    <div class="student-meta"><?php echo h($row['approved_by'] ?: 'Admin'); ?></div>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($row['display_date'])): ?>
                                    <strong><?php echo h(date('d M Y', strtotime($row['display_date']))); ?></strong>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="actions">
                                    <?php if ($status !== 'Approved'): ?>
                                        <form method="post">
                                            <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
                                            <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">
                                            <input type="hidden" name="action" value="approve">
                                            <button class="btn btn-success btn-sm" type="submit"><i class="fa-solid fa-check me-1"></i>Approve</button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($status !== 'Rejected'): ?>
                                        <form method="post">
                                            <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
                                            <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">
                                            <input type="hidden" name="action" value="reject">
                                            <button class="btn btn-warning btn-sm" type="submit"><i class="fa-solid fa-xmark me-1"></i>Reject</button>
                                        </form>
                                    <?php endif; ?>

                                    <form method="post" onsubmit="return confirm('क्या आप इस सुविचार को permanently delete करना चाहते हैं?');">
                                        <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
                                        <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <button class="btn btn-outline-danger btn-sm" type="submit"><i class="fa-solid fa-trash me-1"></i>Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
