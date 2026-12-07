<?php

error_reporting(E_ALL);
ini_set('display_errors', '1');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

/* =========================================================
   UPCOMING EVENTS - ADMIN CONTROL
   ========================================================= */

date_default_timezone_set('Asia/Kolkata');

$uploadDir = "../../uploads/upcoming-events/";

if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0755, true);
}

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function normalizeDateTime(?string $value): ?string
{
    $value = trim((string)$value);

    if ($value === '') {
        return null;
    }

    $dt = DateTime::createFromFormat('Y-m-d\TH:i', $value);

    if (!$dt || DateTime::getLastErrors() && is_array(DateTime::getLastErrors()) && (DateTime::getLastErrors()['warning_count'] > 0 || DateTime::getLastErrors()['error_count'] > 0)) {
        return null;
    }

    return $dt->format('Y-m-d H:i:s');
}

function localDateTimeValue(?string $value): string
{
    $value = trim((string)$value);

    if ($value === '') {
        return '';
    }

    $timestamp = strtotime($value);

    return $timestamp ? date('Y-m-d\TH:i', $timestamp) : '';
}

$success = '';
$error   = '';

/* =========================================================
   DELETE EVENT
   ========================================================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['action']) &&
    $_POST['action'] === 'delete'
) {
    $id = (int)($_POST['id'] ?? 0);

    if ($id <= 0) {
        $error = "Invalid event.";
    } else {
        try {
            $stmt = $conn->prepare("
                SELECT photo
                FROM upcoming_events
                WHERE id=?
                LIMIT 1
            ");
            $stmt->execute([$id]);
            $event = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$event) {
                $error = "Event not found.";
            } else {
                $delete = $conn->prepare("
                    DELETE FROM upcoming_events
                    WHERE id=?
                    LIMIT 1
                ");
                $delete->execute([$id]);

                if (!empty($event['photo'])) {
                    $oldPath = $uploadDir . basename($event['photo']);

                    if (is_file($oldPath)) {
                        @unlink($oldPath);
                    }
                }

                $success = "Event deleted successfully.";
            }
        } catch (Throwable $e) {
            error_log("Upcoming Event Delete Error: " . $e->getMessage());
            $error = "Event delete नहीं हो पाया।";
        }
    }
}

/* =========================================================
   ADD / EDIT EVENT
   ========================================================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['action']) &&
    in_array($_POST['action'], ['add', 'edit'], true)
) {
    $action = $_POST['action'];
    $id           = (int)($_POST['id'] ?? 0);
    $title        = trim((string)($_POST['title'] ?? ''));
    $date         = trim((string)($_POST['event_date'] ?? ''));
    $status       = trim((string)($_POST['status'] ?? 'Upcoming'));
    $displayOrder = (int)($_POST['display_order'] ?? 1);
    $slideSeconds = (int)($_POST['slide_seconds'] ?? 5);
    $showFromRaw  = trim((string)($_POST['show_from'] ?? ''));
    $showUntilRaw = trim((string)($_POST['show_until'] ?? ''));
    $showFrom     = normalizeDateTime($showFromRaw);
    $showUntil    = normalizeDateTime($showUntilRaw);

    $allowedStatuses = [
        'Upcoming',
        'Ongoing',
        'Completed'
    ];

    if ($title === '') {
        $error = "Event title जरूरी है।";
    } elseif (
        !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
        || ($timestamp = strtotime($date)) === false
        || date('Y-m-d', $timestamp) !== $date
    ) {
        $error = "Valid event date चुनें।";
    } elseif (!in_array($status, $allowedStatuses, true)) {
        $error = "Invalid event status.";
    } elseif ($displayOrder < 1 || $displayOrder > 999) {
        $error = "Display number 1 से 999 के बीच रखें।";
    } elseif ($slideSeconds < 3 || $slideSeconds > 30) {
        $error = "Slide time 3 से 30 seconds के बीच रखें।";
    } elseif (($showFromRaw !== '' && $showFrom === null) || ($showUntilRaw !== '' && $showUntil === null)) {
        $error = "Show From / Show Until का समय सही चुनें।";
    } elseif ($showFrom !== null && $showUntil !== null && strtotime($showUntil) <= strtotime($showFrom)) {
        $error = "Show Until, Show From के बाद होना चाहिए।";
    } elseif ($action === 'edit' && $id <= 0) {
        $error = "Invalid event ID.";
    } else {

        $newPhotoName = null;
        $oldPhotoName = null;

        try {

            /* -----------------------------------------
               EXISTING EVENT FOR EDIT
               ----------------------------------------- */

            if ($action === 'edit') {
                $find = $conn->prepare("
                    SELECT photo
                    FROM upcoming_events
                    WHERE id=?
                    LIMIT 1
                ");
                $find->execute([$id]);
                $existing = $find->fetch(PDO::FETCH_ASSOC);

                if (!$existing) {
                    throw new RuntimeException("Event not found.");
                }

                $oldPhotoName = trim((string)($existing['photo'] ?? ''));
            }

            /* -----------------------------------------
               OPTIONAL PHOTO UPLOAD
               ----------------------------------------- */

            if (
                isset($_FILES['photo']) &&
                is_array($_FILES['photo']) &&
                ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
            ) {
                if ($_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
                    throw new RuntimeException("Photo upload failed.");
                }

                if ((int)$_FILES['photo']['size'] > 5 * 1024 * 1024) {
                    throw new RuntimeException("Photo 5 MB से ज्यादा नहीं होनी चाहिए।");
                }

                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime  = $finfo->file($_FILES['photo']['tmp_name']);

                $allowedMime = [
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    'image/webp' => 'webp',
                ];

                if (!isset($allowedMime[$mime])) {
                    throw new RuntimeException("केवल JPG, PNG या WEBP photo upload करें।");
                }

                $newPhotoName =
                    'event_' .
                    time() .
                    '_' .
                    bin2hex(random_bytes(6)) .
                    '.' .
                    $allowedMime[$mime];

                $newPhotoPath = $uploadDir . $newPhotoName;

                if (!move_uploaded_file($_FILES['photo']['tmp_name'], $newPhotoPath)) {
                    throw new RuntimeException("Photo save नहीं हो पाया।");
                }
            }

            /* -----------------------------------------
               SAVE
               ----------------------------------------- */

            if ($action === 'add') {

                $stmt = $conn->prepare("
                    INSERT INTO upcoming_events
                    (
                        title,
                        event_date,
                        status,
                        photo,
                        display_order,
                        slide_seconds,
                        show_from,
                        show_until
                    )
                    VALUES
                    (
                        ?, ?, ?, ?, ?, ?, ?, ?
                    )
                ");

                $stmt->execute([
                    $title,
                    $date,
                    $status,
                    $newPhotoName,
                    $displayOrder,
                    $slideSeconds,
                    $showFrom,
                    $showUntil
                ]);

                $success = "Event added successfully.";

            } else {

                if ($newPhotoName !== null) {

                    $stmt = $conn->prepare("
                        UPDATE upcoming_events
                        SET
                            title=?,
                            event_date=?,
                            status=?,
                            photo=?,
                            display_order=?,
                            slide_seconds=?,
                            show_from=?,
                            show_until=?
                        WHERE id=?
                        LIMIT 1
                    ");

                    $stmt->execute([
                        $title,
                        $date,
                        $status,
                        $newPhotoName,
                        $displayOrder,
                        $slideSeconds,
                        $showFrom,
                        $showUntil,
                        $id
                    ]);

                    if (
                        $oldPhotoName !== '' &&
                        $oldPhotoName !== '0'
                    ) {
                        $oldPath = $uploadDir . basename($oldPhotoName);

                        if (is_file($oldPath)) {
                            @unlink($oldPath);
                        }
                    }

                } else {

                    $stmt = $conn->prepare("
                        UPDATE upcoming_events
                        SET
                            title=?,
                            event_date=?,
                            status=?,
                            display_order=?,
                            slide_seconds=?,
                            show_from=?,
                            show_until=?
                        WHERE id=?
                        LIMIT 1
                    ");

                    $stmt->execute([
                        $title,
                        $date,
                        $status,
                        $displayOrder,
                        $slideSeconds,
                        $showFrom,
                        $showUntil,
                        $id
                    ]);
                }

                $success = "Event updated successfully.";
            }

        } catch (Throwable $e) {

            if (
                $newPhotoName !== null &&
                is_file($uploadDir . basename($newPhotoName))
            ) {
                @unlink($uploadDir . basename($newPhotoName));
            }

            error_log("Upcoming Event Save Error: " . $e->getMessage());
            $error = $e->getMessage();
        }
    }
}

/* =========================================================
   EDIT EVENT DATA
   ========================================================= */

$editEvent = null;

if (isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];

    if ($editId > 0) {
        $stmt = $conn->prepare("
            SELECT *
            FROM upcoming_events
            WHERE id=?
            LIMIT 1
        ");
        $stmt->execute([$editId]);
        $editEvent = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}

/* =========================================================
   ALL EVENTS
   ========================================================= */

$stmt = $conn->query("
    SELECT
        id,
        title,
        event_date,
        status,
        photo,
        display_order,
        slide_seconds,
        show_from,
        show_until,
        created_at,
        updated_at
    FROM upcoming_events
    ORDER BY display_order ASC, event_date ASC, id ASC
");

$events = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalEvents = count($events);

$activeEvents = 0;

foreach ($events as $event) {
    if (
        in_array(
            $event['status'],
            ['Upcoming', 'Ongoing'],
            true
        )
    ) {
        $activeEvents++;
    }
}

?>
<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width,initial-scale=1"
>

<title>Upcoming Events</title>

<link
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    rel="stylesheet"
>

<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
>

<link
    rel="stylesheet"
    href="../../assets/css/admin.css"
>

<style>

body{
    background:#f4f7fb;
}

.event-page{
    padding:22px 0 50px;
}

.hero-box{
    border-radius:24px;
    padding:26px;
    color:#fff;
    background:
        linear-gradient(
            135deg,
            #2563eb,
            #7c3aed
        );
    box-shadow:
        0 14px 32px rgba(37,99,235,.18);
    margin-bottom:20px;
}

.hero-box h2{
    margin:0 0 7px;
    font-size:28px;
    font-weight:800;
}

.hero-box p{
    margin:0;
    opacity:.9;
    font-size:13px;
    line-height:1.6;
}

.stat-grid{
    display:grid;
    grid-template-columns:
        repeat(2,minmax(0,1fr));
    gap:14px;
    margin-bottom:20px;
}

.stat-card{
    background:#fff;
    border-radius:18px;
    padding:18px;
    box-shadow:0 8px 25px rgba(15,23,42,.06);
}

.stat-label{
    color:#64748b;
    font-size:12px;
    font-weight:700;
}

.stat-value{
    margin-top:4px;
    color:#0f172a;
    font-size:25px;
    font-weight:900;
}

.card-box{
    background:#fff;
    border-radius:20px;
    padding:20px;
    box-shadow:0 8px 25px rgba(15,23,42,.06);
    margin-bottom:20px;
}

.card-box h4{
    margin:0 0 16px;
    color:#0f172a;
    font-size:18px;
    font-weight:800;
}

.form-label{
    font-size:12px;
    font-weight:800;
    color:#475569;
}

.form-control,
.form-select{
    min-height:45px;
    border-radius:12px;
    border:1px solid #dbe3ee;
    font-size:13px;
}

.form-control:focus,
.form-select:focus{
    border-color:#2563eb;
    box-shadow:0 0 0 3px rgba(37,99,235,.10);
}

.photo-preview{
    width:100%;
    max-width:180px;
    height:105px;
    object-fit:cover;
    border-radius:14px;
    display:block;
    margin-bottom:10px;
    border:1px solid #e2e8f0;
}

.event-item{
    display:flex;
    gap:15px;
    align-items:center;
    padding:15px 0;
    border-bottom:1px solid #edf2f7;
}

.event-item:last-child{
    border-bottom:0;
}

.event-photo-wrap{
    width:105px;
    flex:0 0 105px;
}

.event-photo{
    width:105px;
    height:78px;
    border-radius:14px;
    object-fit:cover;
    background:#eef2f7;
    display:block;
}

.event-no-photo{
    width:105px;
    height:78px;
    border-radius:14px;
    background:#f1f5f9;
    display:flex;
    align-items:center;
    justify-content:center;
    color:#94a3b8;
    font-size:24px;
}

.event-main{
    min-width:0;
    flex:1;
}

.event-title{
    font-size:16px;
    font-weight:900;
    color:#0f172a;
}

.event-date{
    margin-top:4px;
    color:#64748b;
    font-size:11px;
}

.event-status{
    display:inline-flex;
    margin-top:7px;
    padding:5px 9px;
    border-radius:999px;
    font-size:10px;
    font-weight:800;
}

.status-upcoming{
    background:#eff6ff;
    color:#2563eb;
}

.status-ongoing{
    background:#ecfdf5;
    color:#059669;
}

.status-completed{
    background:#f1f5f9;
    color:#64748b;
}

.event-actions{
    display:flex;
    gap:7px;
    flex-wrap:wrap;
    justify-content:flex-end;
}

.action-btn{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:5px;
    min-height:36px;
    padding:7px 11px;
    border-radius:10px;
    border:0;
    font-size:11px;
    font-weight:800;
    text-decoration:none;
}

.btn-edit{
    background:#eff6ff;
    color:#2563eb;
}

.btn-delete{
    background:#fef2f2;
    color:#dc2626;
}

.empty-box{
    padding:45px 20px;
    text-align:center;
    color:#94a3b8;
}

.empty-box i{
    font-size:38px;
    margin-bottom:12px;
}

.alert{
    border-radius:14px;
    font-size:13px;
    border:0;
}

@media(max-width:700px){

    .event-page{
        padding:14px 0 35px;
    }

    .hero-box{
        padding:21px;
        border-radius:20px;
    }

    .hero-box h2{
        font-size:23px;
    }

    .stat-grid{
        grid-template-columns:1fr 1fr;
    }

    .card-box{
        padding:15px;
        border-radius:18px;
    }

    .event-item{
        align-items:flex-start;
        flex-wrap:wrap;
    }

    .event-photo-wrap{
        width:100%;
        flex:0 0 100%;
    }

    .event-photo,
    .event-no-photo{
        width:100%;
        height:170px;
    }

    .event-actions{
        width:100%;
        justify-content:flex-start;
    }
}

</style>

</head>

<body>

<?php include("../includes/sidebar.php"); ?>

<div class="main-content">

<?php include("../includes/topbar.php"); ?>

<div class="container-fluid">

<div class="event-page">

<div class="hero-box">

<h2>
    <i class="fa-solid fa-calendar-days me-2"></i>
    Upcoming Events
</h2>

<p>
    Student dashboard पर दिखने वाले events को यहाँ से
    Add, Edit, Photo, Status, Display Order और Slide Time control करें।
    Show From / Show Until से schedule भी कर सकते हैं।
</p>

</div>

<?php if ($success !== ''): ?>

<div class="alert alert-success">
    <i class="fa-solid fa-circle-check me-1"></i>
    <?=h($success)?>
</div>

<?php endif; ?>

<?php if ($error !== ''): ?>

<div class="alert alert-danger">
    <i class="fa-solid fa-circle-exclamation me-1"></i>
    <?=h($error)?>
</div>

<?php endif; ?>

<div class="stat-grid">

<div class="stat-card">

<div class="stat-label">
    Total Events
</div>

<div class="stat-value">
    <?=number_format($totalEvents)?>
</div>

</div>

<div class="stat-card">

<div class="stat-label">
    Active Events
</div>

<div class="stat-value">
    <?=number_format($activeEvents)?>
</div>

</div>

</div>

<div class="card-box">

<h4>

<i class="fa-solid <?=$editEvent ? 'fa-pen-to-square' : 'fa-plus-circle'?> me-2"></i>

<?=$editEvent ? 'Edit Event' : 'Add New Event'?>

</h4>

<form
    method="post"
    enctype="multipart/form-data"
>

<input
    type="hidden"
    name="action"
    value="<?=$editEvent ? 'edit' : 'add'?>"
>

<?php if ($editEvent): ?>

<input
    type="hidden"
    name="id"
    value="<?= (int)$editEvent['id'] ?>"
>

<?php endif; ?>

<div class="row g-3">

<div class="col-md-5">

<label class="form-label">
    Event Title
</label>

<input
    type="text"
    name="title"
    class="form-control"
    maxlength="200"
    required
    value="<?=h($editEvent['title'] ?? '')?>"
    placeholder="जैसे — Durga Puja"
>

</div>

<div class="col-md-3">

<label class="form-label">
    Event Date
</label>

<input
    type="date"
    name="event_date"
    class="form-control"
    required
    value="<?=h($editEvent['event_date'] ?? '')?>"
>

</div>

<div class="col-md-4">

<label class="form-label">
    Status
</label>

<select
    name="status"
    class="form-select"
    required
>

<?php
$currentStatus =
    $editEvent['status']
    ?? 'Upcoming';

foreach (
    [
        'Upcoming',
        'Ongoing',
        'Completed'
    ] as $statusOption
):
?>

<option
    value="<?=h($statusOption)?>"
    <?=$currentStatus === $statusOption ? 'selected' : ''?>
>
    <?=h($statusOption)?>
</option>

<?php endforeach; ?>

</select>

</div>

<div class="col-md-2">

<label class="form-label">
    Display No.
</label>

<input
    type="number"
    name="display_order"
    class="form-control"
    min="1"
    max="999"
    required
    value="<?=h($editEvent['display_order'] ?? 1)?>"
>

<div class="small text-muted mt-2">
    1 पहले, 2 बाद में...
</div>

</div>

<div class="col-md-2">

<label class="form-label">
    Slide Time (sec)
</label>

<input
    type="number"
    name="slide_seconds"
    class="form-control"
    min="3"
    max="30"
    required
    value="<?=h($editEvent['slide_seconds'] ?? 5)?>"
>

<div class="small text-muted mt-2">
    3–30 sec
</div>

</div>

<div class="col-md-3">

<label class="form-label">
    Show From <span class="text-muted">(Optional)</span>
</label>

<input
    type="datetime-local"
    name="show_from"
    class="form-control"
    value="<?=h(localDateTimeValue($editEvent['show_from'] ?? null))?>"
>

</div>

<div class="col-md-3">

<label class="form-label">
    Show Until <span class="text-muted">(Optional)</span>
</label>

<input
    type="datetime-local"
    name="show_until"
    class="form-control"
    value="<?=h(localDateTimeValue($editEvent['show_until'] ?? null))?>"
>

</div>

<div class="col-md-8">

<label class="form-label">
    Event Photo
    <span class="text-muted">
        (Optional)
    </span>
</label>

<?php if (
    $editEvent &&
    !empty($editEvent['photo']) &&
    is_file($uploadDir . basename($editEvent['photo']))
): ?>

<img
    src="../../uploads/upcoming-events/<?=h(basename($editEvent['photo']))?>"
    class="photo-preview"
    alt="Current event photo"
>

<?php endif; ?>

<input
    type="file"
    name="photo"
    class="form-control"
    accept="image/jpeg,image/png,image/webp"
>

<div class="small text-muted mt-2">
    JPG, PNG या WEBP — अधिकतम 5 MB.
    Photo नहीं देंगे तो event बिना photo भी चलेगा।
</div>

</div>

<div class="col-md-4 d-flex align-items-end gap-2">

<button
    type="submit"
    class="btn btn-primary w-100"
>

<i class="fa-solid <?=$editEvent ? 'fa-floppy-disk' : 'fa-calendar-plus'?> me-1"></i>

<?=$editEvent ? 'Update Event' : 'Add Event'?>

</button>

<?php if ($editEvent): ?>

<a
    href="index.php"
    class="btn btn-light w-100"
>
    Cancel
</a>

<?php endif; ?>

</div>

</div>

</form>

</div>

<div class="card-box">

<h4>

<i class="fa-solid fa-list me-2"></i>

All Events

</h4>

<?php if (empty($events)): ?>

<div class="empty-box">

<i class="fa-regular fa-calendar-xmark"></i>

<div>
    अभी कोई event add नहीं किया गया है।
</div>

</div>

<?php else: ?>

<?php foreach ($events as $event): ?>

<?php

$statusClass = match ($event['status']) {
    'Ongoing'   => 'status-ongoing',
    'Completed' => 'status-completed',
    default     => 'status-upcoming',
};

$formattedDate = date(
    'd F Y',
    strtotime($event['event_date'])
);

?>

<div class="event-item">

<div class="event-photo-wrap">

<?php if (
    !empty($event['photo']) &&
    is_file($uploadDir . basename($event['photo']))
): ?>

<img
    src="../../uploads/upcoming-events/<?=h(basename($event['photo']))?>"
    class="event-photo"
    alt="<?=h($event['title'])?>"
>

<?php else: ?>

<div class="event-no-photo">
    <i class="fa-regular fa-calendar"></i>
</div>

<?php endif; ?>

</div>

<div class="event-main">

<div class="event-title">
    <?=h($event['title'])?>
</div>

<div class="event-date">
    <i class="fa-regular fa-calendar me-1"></i>
    <?=h($formattedDate)?>
</div>

<div class="small text-muted mt-1">
    #<?=number_format((int)($event['display_order'] ?? 1))?>
    · <?=$event['slide_seconds'] ?? 5?> sec
<?php if (!empty($event['show_from']) || !empty($event['show_until'])): ?>
    · Scheduled
<?php endif; ?>
</div>

<span class="event-status <?=$statusClass?>">
    <?=h($event['status'])?>
</span>

</div>

<div class="event-actions">

<a
    href="?edit=<?=(int)$event['id']?>"
    class="action-btn btn-edit"
>
    <i class="fa-solid fa-pen"></i>
    Edit
</a>

<form
    method="post"
    onsubmit="return confirm('इस event को delete करना है?');"
>

<input
    type="hidden"
    name="action"
    value="delete"
>

<input
    type="hidden"
    name="id"
    value="<?=(int)$event['id']?>"
>

<button
    type="submit"
    class="action-btn btn-delete"
>
    <i class="fa-solid fa-trash"></i>
    Delete
</button>

</form>

</div>

</div>

<?php endforeach; ?>

<?php endif; ?>

</div>

</div>

</div>

</div>

</body>
</html>
