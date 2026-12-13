<?php
require_once __DIR__ . '/_bootstrap.php';

$stmt = $conn->query("
    SELECT *
    FROM dashboard_video_offers
    ORDER BY display_order ASC, id DESC
");
$offers = $stmt->fetchAll(PDO::FETCH_ASSOC);
$flash = getFlash();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>New Offer Video</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<link rel="stylesheet" href="../assets/css/admin.css">
<style>
body{background:#f5f7fb}
.page-head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
.page-card{border:0;border-radius:20px;box-shadow:0 12px 35px rgba(15,23,42,.08);overflow:hidden}
.offer-poster{width:90px;height:62px;object-fit:cover;border-radius:12px;background:#e9eef7}
.offer-title{font-weight:800;color:#172033}
.meta{font-size:12px;color:#64748b;line-height:1.55}
.badge-soft{border-radius:999px;padding:7px 10px;font-weight:800;font-size:11px}
@media(max-width:767.98px){
    .table-responsive{border-radius:15px}
    .offer-poster{width:72px;height:52px}
}
</style>
</head>
<body>
<?php include("../includes/sidebar.php"); ?>

<div class="main-content">
<?php include("../includes/topbar.php"); ?>

<div class="container-fluid py-4">
    <div class="page-head mb-3">
        <div>
            <h3 class="fw-bold mb-1">🎬 New Offer Video</h3>
            <div class="text-muted">Student Dashboard पर दिखने वाले video offers manage करें।</div>
        </div>
        <a href="add.php" class="btn btn-primary rounded-pill px-4">
            <i class="fa-solid fa-plus me-1"></i> Add New Offer
        </a>
    </div>

    <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show">
            <?= e($flash['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card page-card">
        <div class="card-body p-0">
            <?php if (!$offers): ?>
                <div class="text-center py-5">
                    <div class="display-5 mb-3">🎬</div>
                    <h5 class="fw-bold">अभी कोई Offer Video नहीं है</h5>
                    <p class="text-muted">पहला offer बनाने के लिए नीचे दिए button का इस्तेमाल करें।</p>
                    <a href="add.php" class="btn btn-primary rounded-pill px-4">
                        <i class="fa-solid fa-plus me-1"></i> Create Offer
                    </a>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Offer</th>
                                <th>Target</th>
                                <th>Timing</th>
                                <th>Schedule</th>
                                <th>Status</th>
                                <th class="text-end pe-3">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($offers as $row): ?>
                            <?php [$statusText, $statusClass] = scheduleStatus($row); ?>
                            <tr>
                                <td class="ps-3">
                                    <div class="d-flex align-items-center gap-3">
                                        <img
                                            src="<?= e(PJMC_VIDEO_OFFER_POSTER_URL . '/' . basename($row['poster'])) ?>"
                                            class="offer-poster"
                                            alt="Poster"
                                        >
                                        <div>
                                            <div class="offer-title"><?= e($row['title']) ?></div>
                                            <div class="meta">
                                                Delay: <?= (int)$row['display_delay_seconds'] ?> sec
                                                · <?= e(frequencyText($row)) ?>
                                                <?php if (!empty($row['voice'])): ?> · 🔊 Voice<?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td><?= e(formatTarget($row)) ?></td>
                                <td>
                                    <div class="meta">
                                        Order: <strong><?= (int)$row['display_order'] ?></strong><br>
                                        Delay: <strong><?= (int)$row['display_delay_seconds'] ?>s</strong>
                                    </div>
                                </td>
                                <td>
                                    <div class="meta">
                                        From:
                                        <?= $row['show_from'] ? e(date('d M Y, h:i A', strtotime($row['show_from']))) : 'Immediately' ?><br>
                                        Until:
                                        <?= $row['show_until'] ? e(date('d M Y, h:i A', strtotime($row['show_until']))) : 'No End' ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge bg-<?= e($statusClass) ?> badge-soft">
                                        <?= e($statusText) ?>
                                    </span>
                                </td>
                                <td class="text-end pe-3">
                                    <div class="d-inline-flex gap-1">
                                        <a href="edit.php?id=<?= (int)$row['id'] ?>" class="btn btn-sm btn-outline-primary" title="Edit">
                                            <i class="fa-solid fa-pen"></i>
                                        </a>

                                        <form action="toggle.php" method="post" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?= e(videoOfferCsrf()) ?>">
                                            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-warning" title="Toggle">
                                                <i class="fa-solid <?= (int)$row['is_active'] === 1 ? 'fa-pause' : 'fa-play' ?>"></i>
                                            </button>
                                        </form>

                                        <form action="delete.php" method="post" class="d-inline" onsubmit="return confirm('यह offer permanently delete करना है?');">
                                            <input type="hidden" name="csrf_token" value="<?= e(videoOfferCsrf()) ?>">
                                            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete">
                                                <i class="fa-solid fa-trash"></i>
                                            </button>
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
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
