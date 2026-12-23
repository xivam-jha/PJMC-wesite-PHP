
<?php

error_reporting(E_ALL);
ini_set('display_errors', '0');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['admin_id'])) {
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . '/../../config.php';

header('Cache-Control: no-store');

/* =========================================
   HELPERS
========================================= */

function studioEscape($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

/* =========================================
   STUDENT DATABASE
========================================= */

$students = [];
$loadError = false;

try {

    $students = $conn->query("
        SELECT
            id,
            student_name,
            mobile,
            admission_no,
            class
        FROM students
        ORDER BY student_name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    $loadError = true;

    error_log(
        'PJMC Notification Studio: '
        . $e->getMessage()
    );
}

$totalStudents = count($students);

$classCounts = [];

foreach ($students as $student) {

    $class = (string)$student['class'];

    $classCounts[$class] =
        ($classCounts[$class] ?? 0) + 1;
}

$successMessage = $_SESSION['success'] ?? '';
$errorMessage = $_SESSION['error'] ?? '';

unset($_SESSION['success'], $_SESSION['error']);

$icons = [
    'fa-bell' => 'General',
    'fa-book' => 'Study',
    'fa-bullhorn' => 'Notice',
    'fa-indian-rupee-sign' => 'Fee',
    'fa-trophy' => 'Result',
    'fa-birthday-cake' => 'Birthday',
    'fa-rocket' => 'Space Explorer',
    'fa-graduation-cap' => 'Education',
    'fa-calendar-days' => 'Event',
    'fa-circle-exclamation' => 'Important',
    'fa-gift' => 'Special Offer',
    'fa-star' => 'Premium',
    'fa-clock' => 'Reminder',
    'fa-gamepad' => 'Games',
    'fa-circle-info' => 'Information'
];

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1">

<title>Notification Studio | PJMC</title>

<link rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<link rel="stylesheet"
      href="../assets/css/admin.css">

<style>

/* =========================================
   PREMIUM GLASS THEME
========================================= */

body {
    background: #edf2fa;
}

.studio {

    --primary: #5268ce;
    --primary-dark: #3e52b4;
    --ink: #24334d;
    --muted: #78849a;
    --line: #dce4f0;
    --surface: rgba(255,255,255,.72);

    color: var(--ink);

    padding: 24px;

    min-height: 100vh;

    background:
        radial-gradient(
            circle at 5% 0%,
            #dbe5ff,
            transparent 40%
        ),
        radial-gradient(
            circle at 100% 50%,
            #e9e1fc,
            transparent 45%
        ),
        #edf2fa;
}

.studio * {
    box-sizing: border-box;
}

.studio [hidden] {
    display: none !important;
}

.studio button,
.studio a,
.studio input,
.studio select,
.studio textarea {
    -webkit-tap-highlight-color: transparent;
}

.studio .glass {

    background: var(--surface);

    backdrop-filter: blur(24px);

    -webkit-backdrop-filter: blur(24px);

    border: 1px solid rgba(255,255,255,.96);

    border-radius: 23px;

    box-shadow:
        0 8px 30px rgba(45,66,110,.07);
}

/* =========================================
   TOP HEADER
========================================= */

.studio-header {

    display: flex;

    align-items: center;

    justify-content: space-between;

    gap: 15px;

    margin-bottom: 24px;
}

.studio-brand {

    display: flex;

    align-items: center;

    gap: 15px;
}

.studio-logo {

    width: 60px;
    height: 60px;

    flex-shrink: 0;

    border-radius: 20px;

    display: grid;

    place-items: center;

    background: linear-gradient(
        145deg,#ffffff,#e1e8ff
    );

    color: var(--primary);

    border: 1px solid white;

    font-size: 25px;

    box-shadow:
        0 6px 20px rgba(70,95,165,.12);
}

.studio-eyebrow {

    font-size: 10px;

    font-weight: 800;

    letter-spacing: 2px;

    color: var(--primary);

    margin-bottom: 5px;
}

.studio h1 {

    font-size: 27px;

    font-weight: 800;

    letter-spacing: -.7px;

    margin: 0;
}

.studio-subtitle {

    color: var(--muted);

    font-size: 13px;

    margin: 5px 0 0;
}

.studio-history {

    display: inline-flex;

    align-items: center;

    gap: 8px;

    padding: 12px 17px;

    border-radius: 13px;

    color: var(--primary);

    background: rgba(255,255,255,.8);

    border: 1px solid white;

    text-decoration: none;

    font-size: 13px;

    font-weight: 700;
}

/* =========================================
   EDITOR LAYOUT
========================================= */

.studio-layout {

    display: grid;

    grid-template-columns:
        minmax(0,1fr) minmax(290px,340px);

    align-items: start;

    gap: 22px;
}

.editor-column {
    min-width: 0;
}

.editor-section {

    padding: 23px;

    margin-bottom: 17px;
}

.section-head {

    display: flex;

    gap: 12px;

    align-items: center;

    margin-bottom: 20px;
}

.section-number {

    width: 40px;
    height: 40px;

    border-radius: 13px;

    display: grid;

    place-items: center;

    flex-shrink: 0;

    background: #e7edff;

    color: var(--primary);

    font-size: 13px;

    font-weight: 800;
}

.section-head h2 {

    font-size: 16px;

    font-weight: 800;

    margin: 0 0 4px;
}

.section-head p {

    font-size: 11px;

    color: var(--muted);

    margin: 0;
}

.optional-label {

    margin-left: auto;

    font-size: 11px;

    color: var(--muted);
}

/* =========================================
   INPUTS
========================================= */

.studio .form-label {

    font-size: 13px;

    font-weight: 700;

    margin-bottom: 8px;
}

.studio .form-control,
.studio .form-select {

    min-height: 47px;

    border: 1px solid var(--line);

    border-radius: 12px;

    background: rgba(255,255,255,.85);

    font-size: 13px;

    color: var(--ink);

    padding: 11px 14px;
}

.studio .form-control:focus,
.studio .form-select:focus {

    border-color: #8194df;

    box-shadow:
        0 0 0 4px rgba(82,104,206,.09);
}

.studio textarea.form-control {

    min-height: 130px;

    resize: vertical;

    line-height: 1.7;
}

.field-counter {

    text-align: right;

    margin-top: 6px;

    color: var(--muted);

    font-size: 11px;
}

/* =========================================
   AUDIENCE
========================================= */

.audience-grid {

    display: grid;

    grid-template-columns: repeat(3,1fr);

    gap: 10px;
}

.audience-option {

    position: relative;

    min-width: 0;
}

.audience-option input,
.class-option input,
.student-option input {

    position: absolute;

    opacity: 0;

    width: 1px;

    height: 1px;
}

.audience-card {

    position: relative;

    min-height: 115px;

    border: 1px solid var(--line);

    border-radius: 16px;

    background: rgba(255,255,255,.7);

    cursor: pointer;

    display: flex;

    flex-direction: column;

    align-items: flex-start;

    padding: 13px;

    gap: 9px;

    transition: .2s ease;
}

.audience-card > i {

    font-size: 18px;

    color: var(--primary);

    width: 36px;

    height: 36px;

    display: grid;

    place-items: center;

    border-radius: 11px;

    background: #e9edfb;
}

.audience-title {

    font-size: 12px;

    font-weight: 800;
}

.audience-caption {

    color: var(--muted);

    font-size: 10px;
}

.radio-indicator {

    position: absolute;

    right: 10px;

    top: 12px;

    width: 16px;

    height: 16px;

    border-radius: 50%;

    border: 1.5px solid #c9d2e3;
}

.audience-option input:checked
+ .audience-card {

    background: #eaf0ff;

    border-color: #8395dc;

    box-shadow:
        0 4px 15px rgba(82,104,206,.08);
}

.audience-option input:checked
+ .audience-card .radio-indicator {

    background: var(--primary);

    border: 4px solid #d5dfff;
}

.audience-option input:focus-visible
+ .audience-card,

.class-option input:focus-visible
+ .class-card,

.student-option input:focus-visible
+ .student-card {

    outline: 3px solid #8194df;

    outline-offset: 2px;
}

/* =========================================
   CLASS SELECTION
========================================= */

.selection-panel {

    margin-top: 16px;

    background: rgba(242,246,253,.8);

    border: 1px solid #dce4f0;

    border-radius: 17px;

    padding: 15px;
}

.selection-toolbar {

    display: flex;

    align-items: center;

    justify-content: space-between;

    flex-wrap: wrap;

    gap: 8px;

    margin-bottom: 13px;
}

.selection-count {

    font-size: 12px;

    font-weight: 700;

    color: var(--primary);
}

.small-tool {

    border: 0;

    background: #e4eaf7;

    border-radius: 9px;

    padding: 7px 10px;

    font-size: 11px;

    color: #4c5e80;

    font-weight: 700;
}

.class-grid {

    display: grid;

    grid-template-columns: repeat(4,1fr);

    gap: 8px;
}

.class-option {
    position: relative;
}

.class-card {

    cursor: pointer;

    display: flex;

    flex-direction: column;

    align-items: center;

    gap: 4px;

    padding: 12px 5px;

    border: 1px solid var(--line);

    border-radius: 12px;

    background: white;

    font-size: 12px;

    font-weight: 800;
}

.class-card small {

    font-size: 10px;

    color: var(--muted);

    font-weight: 500;
}

.class-option input:checked
+ .class-card {

    color: var(--primary);

    border-color: #8295df;

    background: #e6edff;
}

/* =========================================
   STUDENT LIST
========================================= */

.student-search {

    position: relative;

    margin-bottom: 12px;
}

.student-search > i {

    position: absolute;

    left: 14px;

    top: 16px;

    color: var(--muted);
}

.studio .student-search input {

    padding-left: 39px;
}

.student-list {

    max-height: 340px;

    overflow-y: auto;

    padding: 5px;

    background: rgba(255,255,255,.8);

    border: 1px solid var(--line);

    border-radius: 14px;
}

.student-option {

    display: block;

    position: relative;

    margin: 3px 0;
}

.student-card {

    display: flex;

    align-items: center;

    gap: 10px;

    border-radius: 12px;

    border: 1px solid transparent;

    padding: 10px;

    cursor: pointer;
}

.student-card:hover {
    background: #f2f5fc;
}

.student-avatar {

    display: grid;

    place-items: center;

    width: 40px;
    height: 40px;

    flex-shrink: 0;

    border-radius: 12px;

    background: #e7edff;

    color: var(--primary);

    font-size: 15px;
}

.student-info {

    flex: 1;

    min-width: 0;
}

.student-name {

    font-size: 13px;

    font-weight: 800;

    overflow-wrap: anywhere;
}

.student-meta {

    font-size: 10px;

    line-height: 1.7;

    color: var(--muted);

    overflow-wrap: anywhere;
}

.student-check {

    width: 23px;
    height: 23px;

    display: grid;

    place-items: center;

    flex-shrink: 0;

    border-radius: 7px;

    border: 1px solid #cdd7e8;

    color: transparent;

    font-size: 11px;
}

.student-option input:checked
+ .student-card {

    background: #eaf0ff;

    border-color: #8396dd;
}

.student-option input:checked
+ .student-card .student-check {

    color: white;

    background: var(--primary);
}

.recipient-summary {

    display: flex;

    align-items: center;

    gap: 10px;

    padding: 12px 14px;

    background: rgba(82,104,206,.07);

    border-radius: 12px;

    margin-top: 15px;

    color: var(--primary);

    font-size: 12px;
}

/* =========================================
   ICON SELECTOR
========================================= */

.icon-grid {

    display: grid;

    grid-template-columns: repeat(5,1fr);

    gap: 7px;
}

.icon-choice {

    position: relative;

    min-width: 0;
}

.icon-choice input {

    position: absolute;

    opacity: 0;

    width: 1px;

    height: 1px;
}

.icon-choice-card {

    min-height: 72px;

    display: flex;

    flex-direction: column;

    align-items: center;

    justify-content: center;

    gap: 7px;

    border: 1px solid var(--line);

    border-radius: 12px;

    background: rgba(255,255,255,.75);

    cursor: pointer;

    padding: 8px 3px;

    font-size: 10px;

    text-align: center;
}

.icon-choice-card i {

    color: var(--primary);

    font-size: 18px;
}

.icon-choice input:checked
+ .icon-choice-card {

    background: #e7edff;

    border-color: #8093dd;

    color: var(--primary);

    font-weight: 800;
}

.icon-choice input:focus-visible
+ .icon-choice-card {

    outline: 3px solid #8194df;
}

/* =========================================
   PHOTO DROP ZONE
========================================= */

.photo-drop {

    border: 1.5px dashed #bccbe4;

    border-radius: 18px;

    padding: 25px 15px;

    background: rgba(242,246,253,.7);

    text-align: center;

    cursor: pointer;

    display: block;

    transition: .2s;
}

.photo-drop:hover,
.photo-drop.dragging {

    background: #e5edff;

    border-color: var(--primary);
}

.photo-drop-icon {

    width: 50px;
    height: 50px;

    display: grid;

    place-items: center;

    border-radius: 16px;

    background: white;

    margin: 0 auto 12px;

    font-size: 22px;

    color: var(--primary);
}

.photo-drop-title {

    font-weight: 800;

    font-size: 13px;
}

.photo-hint {

    font-size: 11px;

    color: var(--muted);

    margin-top: 6px;
}

.photo-file {

    position: absolute;

    width: 1px;

    height: 1px;

    opacity: 0;
}

.photo-drop:focus-visible {

    outline: 3px solid #8194df;
}

.photo-selected {

    position: relative;

    margin-top: 12px;

    padding: 10px;

    border: 1px solid var(--line);

    border-radius: 15px;

    background: white;
}

.photo-selected img {

    display: block;

    width: 100%;

    max-height: 260px;

    object-fit: contain;

    background: #edf2fa;

    border-radius: 10px;
}

.photo-file-details {

    display: flex;

    justify-content: space-between;

    align-items: center;

    gap: 10px;

    margin-top: 10px;

    font-size: 11px;

    overflow-wrap: anywhere;
}

.photo-remove {

    flex-shrink: 0;

    border: 0;

    padding: 8px 11px;

    border-radius: 9px;

    background: #ffe8ec;

    color: #d3455c;
}

/* =========================================
   ACTION BUTTONS
========================================= */

.action-card {

    padding: 13px;

    border: 1px solid var(--line);

    border-radius: 15px;

    background: rgba(255,255,255,.6);

    margin-top: 10px;
}

.action-card summary {

    cursor: pointer;

    font-size: 13px;

    font-weight: 800;

    color: var(--primary);
}

.action-fields {

    display: grid;

    grid-template-columns: 1fr 1.6fr;

    gap: 10px;

    margin-top: 15px;
}

.primary-action-card {

    border-color: #c5d1f4;

    background: rgba(232,239,255,.7);
}

/* =========================================
   SEND FOOTER
========================================= */

.editor-footer {

    padding: 18px;

    display: flex;

    justify-content: space-between;

    align-items: center;

    flex-wrap: wrap;

    gap: 12px;
}

.studio-cancel {

    color: #60708c;

    background: #e6ebf6;

    border-radius: 12px;

    padding: 13px 18px;

    text-decoration: none;

    font-size: 13px;

    font-weight: 700;
}

.studio-send {

    border: 0;

    border-radius: 13px;

    padding: 14px 24px;

    color: white;

    background: linear-gradient(
        135deg,#647bda,#4359bc
    );

    box-shadow:
        0 7px 20px rgba(67,89,188,.24);

    font-weight: 800;

    font-size: 13px;
}

.studio-send:disabled {

    opacity: .55;

    cursor: not-allowed;
}

/* =========================================
   LIVE PREVIEW
========================================= */

.preview-column {

    position: sticky;

    top: 18px;

    min-width: 0;
}

.preview-panel {

    padding: 19px;
}

.preview-header {

    display: flex;

    justify-content: space-between;

    align-items: center;

    margin-bottom: 17px;
}

.preview-header h3 {

    font-size: 15px;

    margin: 0;

    font-weight: 800;
}

.live-indicator {

    display: inline-flex;

    align-items: center;

    gap: 5px;

    color: #20885c;

    font-size: 10px;

    font-weight: 700;
}

.live-dot {

    width: 7px;
    height: 7px;

    border-radius: 50%;

    background: #28aa70;

    box-shadow:
        0 0 0 4px rgba(40,170,112,.1);
}

.preview-switch {

    display: flex;

    padding: 4px;

    background: #e5eaf5;

    border-radius: 12px;

    gap: 4px;

    margin-bottom: 17px;
}

.preview-switch button {

    border: 0;

    flex: 1;

    padding: 9px 5px;

    border-radius: 9px;

    background: transparent;

    color: var(--muted);

    font-size: 11px;

    font-weight: 700;
}

.preview-switch button.active {

    color: var(--primary);

    background: white;

    box-shadow:
        0 2px 8px rgba(40,60,90,.06);
}

/* =========================================
   PHONE MOCKUP
========================================= */

.preview-phone {

    padding: 8px;

    max-width: 290px;

    margin: 0 auto;

    background: #27354b;

    border-radius: 35px;

    box-shadow:
        0 15px 30px rgba(35,50,75,.18);
}

.preview-screen {

    position: relative;

    min-height: 440px;

    padding: 13px 11px 30px;

    border-radius: 28px;

    overflow: hidden;

    background:
        radial-gradient(
            circle at 80% 0%,
            #e2dfff,
            transparent 50%
        ),
        linear-gradient(
            160deg,#dce7fa,#c3d1eb
        );
}

.preview-phone-status {

    display: flex;

    justify-content: space-between;

    font-size: 11px;

    font-weight: 700;

    margin: 0 4px 21px;

    color: #33435e;
}

.preview-phone-title {

    color: #43536f;

    font-size: 11px;

    font-weight: 800;

    letter-spacing: 1px;

    margin-bottom: 11px;
}

.preview-notification {

    padding: 13px;

    border-radius: 18px;

    background: rgba(255,255,255,.91);

    border: 1px solid white;

    box-shadow:
        0 6px 15px rgba(50,70,110,.08);
}

.preview-app {

    display: flex;

    align-items: center;

    gap: 7px;

    margin-bottom: 11px;
}

.preview-app-icon {

    width: 28px;

    height: 28px;

    border-radius: 9px;

    display: grid;

    place-items: center;

    background: #e5ebff;

    color: var(--primary);
}

.preview-app-name {

    font-size: 10px;

    font-weight: 800;

    flex: 1;
}

.preview-time {

    font-size: 9px;

    color: var(--muted);
}

.preview-notification-title {

    font-size: 14px;

    font-weight: 800;

    line-height: 1.5;

    overflow-wrap: anywhere;
}

.preview-notification-message {

    margin-top: 6px;

    color: #637187;

    font-size: 12px;

    line-height: 1.65;

    white-space: pre-wrap;

    overflow-wrap: anywhere;
}

.preview-image {

    width: 100%;

    max-height: 200px;

    object-fit: contain;

    border-radius: 11px;

    background: #edf2fa;

    margin-top: 10px;
}

.preview-actions {

    display: flex;

    flex-wrap: wrap;

    gap: 5px;

    margin-top: 10px;
}

.preview-action {

    flex: 1 1 auto;

    text-align: center;

    border-radius: 8px;

    padding: 8px 5px;

    background: #edf1ff;

    color: var(--primary);

    font-size: 10px;

    font-weight: 700;

    overflow-wrap: anywhere;
}

.preview-main-button {

    margin-top: 9px;

    padding: 10px;

    border-radius: 10px;

    background: var(--primary);

    color: white;

    text-align: center;

    font-size: 11px;

    font-weight: 700;

    overflow-wrap: anywhere;
}

.phone-navigation {

    width: 85px;

    height: 4px;

    border-radius: 20px;

    background: #8291ae;

    position: absolute;

    bottom: 10px;

    left: 50%;

    transform: translateX(-50%);
}

.preview-caption {

    color: var(--muted);

    margin-top: 15px;

    font-size: 11px;

    text-align: center;

    line-height: 1.6;
}

.preview-phone.push-mode
.preview-notification {

    border-radius: 24px;
}

.preview-info {

    padding: 16px;

    margin-top: 16px;
}

.preview-info-row {

    display: flex;

    align-items: center;

    justify-content: space-between;

    font-size: 12px;

    padding: 8px 0;

    gap: 10px;
}

.preview-info-row span {

    color: var(--muted);
}

/* =========================================
   CONFIRMATION DIALOG
========================================= */

.studio-dialog {

    padding: 25px;

    border: 1px solid white;

    border-radius: 24px;

    width: min(420px,calc(100% - 30px));

    background: #f7f9fe;

    color: var(--ink);

    box-shadow:
        0 25px 80px rgba(20,35,65,.3);
}

.studio-dialog::backdrop {

    background: rgba(30,45,70,.45);

    backdrop-filter: blur(5px);
}

.dialog-icon {

    width: 58px;

    height: 58px;

    display: grid;

    place-items: center;

    border-radius: 18px;

    background: #e5ecff;

    color: var(--primary);

    font-size: 24px;

    margin-bottom: 16px;
}

.dialog-buttons {

    display: flex;

    gap: 10px;

    margin-top: 20px;
}

.dialog-buttons button {
    flex: 1;
}

/* =========================================
   RESPONSIVE DESIGN
========================================= */

@media(max-width:1200px) {

    .studio-layout {

        grid-template-columns:
            minmax(0,1fr) 300px;
    }

    .icon-grid {

        grid-template-columns:
            repeat(4,1fr);
    }
}

@media(max-width:950px) {

    .studio-layout {

        grid-template-columns: 1fr;
    }

    .preview-column {

        position: static;
    }
}

@media(max-width:600px) {

    .studio {

        padding: 13px;
    }

    .studio-header {

        align-items: flex-start;

        flex-wrap: wrap;
    }

    .studio h1 {

        font-size: 21px;
    }

    .studio-logo {

        width: 48px;

        height: 48px;

        font-size: 20px;
    }

    .editor-section {

        padding: 15px;
    }

    .audience-grid {

        grid-template-columns: 1fr;
    }

    .audience-card {

        min-height: 62px;

        flex-direction: row;

        align-items: center;

        padding-right: 33px;
    }

    .class-grid {

        grid-template-columns:
            repeat(3,1fr);
    }

    .icon-grid {

        grid-template-columns:
            repeat(3,1fr);
    }

    .action-fields {

        grid-template-columns: 1fr;
    }

    .studio-send,
    .studio-cancel {

        flex: 1;

        text-align: center;
    }
}

</style>

</head>

<body>

<?php include __DIR__ . '/../includes/sidebar.php'; ?>

<div class="main-content">

<?php include __DIR__ . '/../includes/topbar.php'; ?>

<div class="studio">

<!-- HEADER -->

<header class="studio-header">

    <div class="studio-brand">

        <div class="studio-logo">
            <i class="fa-solid fa-bell"></i>
        </div>

        <div>

            <div class="studio-eyebrow">
                PJMC COMMUNICATION
            </div>

            <h1>Notification Studio</h1>

            <p class="studio-subtitle">
                Create, personalize and send notifications.
            </p>

        </div>

    </div>

    <a href="index.php"
       class="studio-history">

        <i class="fa-solid fa-clock-rotate-left"></i>

        Notification History

    </a>

</header>

<?php if ($successMessage !== ''): ?>

<div class="alert alert-success">

    <i class="fa-solid fa-circle-check"></i>

    <?= studioEscape($successMessage) ?>

</div>

<?php endif; ?>

<?php if ($errorMessage !== '' || $loadError): ?>

<div class="alert alert-danger">

    <?= studioEscape(
        $loadError
        ? 'Unable to load student database.'
        : $errorMessage
    ) ?>

</div>

<?php endif; ?>

<div class="studio-layout">

<!-- EDITOR COLUMN -->

<div class="editor-column">

<form

    method="POST"

    action="insert.php"

    enctype="multipart/form-data"

    id="notificationForm"

>

<!-- =====================================
     01. SELECT AUDIENCE
====================================== -->

<section class="editor-section glass">

    <div class="section-head">

        <div class="section-number">01</div>

        <div>

            <h2>Select Audience</h2>

            <p>Choose who will receive this notification.</p>

        </div>

    </div>

    <div class="audience-grid">

        <?php

        $audiences = [

            [
                'all',
                'All Students',
                'Everyone',
                'fa-users'
            ],

            [
                'class',
                'Selected Classes',
                'Class-wise',
                'fa-graduation-cap'
            ],

            [
                'student',
                'Selected Students',
                'Personal',
                'fa-user-graduate'
            ]

        ];

        ?>

        <?php foreach ($audiences as $audience): ?>

        <label class="audience-option">

            <input

                type="radio"

                name="send_type"

                value="<?= $audience[0] ?>"

                <?= $audience[0] === 'all'
                    ? 'checked' : '' ?>

            >

            <div class="audience-card">

                <i class="fa-solid <?= $audience[3] ?>"></i>

                <div>

                    <div class="audience-title">

                        <?= $audience[1] ?>

                    </div>

                    <div class="audience-caption">

                        <?= $audience[2] ?>

                    </div>

                </div>

                <span class="radio-indicator"></span>

            </div>

        </label>

        <?php endforeach; ?>

    </div>

    <!-- CLASS SELECTOR -->

    <div class="selection-panel"
         id="classBox" hidden>

        <div class="selection-toolbar">

            <span class="selection-count"
                  id="selectedClassCount">

                0 Classes Selected

            </span>

            <div>

                <button type="button"
                        class="small-tool"
                        id="selectAllClasses">

                    Select All

                </button>

                <button type="button"
                        class="small-tool"
                        id="clearClasses">

                    Clear

                </button>

            </div>

        </div>

        <div class="class-grid">

            <?php for ($i = 1; $i <= 12; $i++): ?>

                <label class="class-option">

                    <input

                        type="checkbox"

                        name="class[]"

                        value="<?= $i ?>"

                        data-count="<?= (int)(
                            $classCounts[$i] ?? 0
                        ) ?>"

                    >

                    <div class="class-card">

                        Class <?= $i ?>

                        <small>

                            <?= (int)(
                                $classCounts[$i] ?? 0
                            ) ?> Students

                        </small>

                    </div>

                </label>

            <?php endfor; ?>

        </div>

    </div>

    <!-- STUDENT SELECTOR -->

    <div class="selection-panel"
         id="studentBox" hidden>

        <div class="student-search">

            <i class="fa-solid fa-magnifying-glass"></i>

            <input

                type="search"

                id="studentSearch"

                class="form-control"

                placeholder="Name, mobile, admission no..."

            >

        </div>

        <div class="selection-toolbar">

            <span class="selection-count"
                  id="selectedStudentCount">

                0 Students Selected

            </span>

            <div>

                <button type="button"
                        class="small-tool"
                        id="selectVisibleStudents">

                    Select Visible

                </button>

                <button type="button"
                        class="small-tool"
                        id="clearStudents">

                    Clear

                </button>

            </div>

        </div>

        <div class="student-list">

            <?php foreach ($students as $student): ?>

                <label class="student-option">

                    <input

                        type="checkbox"

                        name="student_id[]"

                        value="<?= (int)$student['id'] ?>"

                    >

                    <div class="student-card">

                        <div class="student-avatar">

                            <i class="fa-solid fa-user"></i>

                        </div>

                        <div class="student-info">

                            <div class="student-name">

                                <?= studioEscape(
                                    $student['student_name']
                                ) ?>

                            </div>

                            <div class="student-meta">

                                Class <?= studioEscape(
                                    $student['class']
                                ) ?>

                                •

                                <?= studioEscape(
                                    $student['admission_no']
                                ) ?>

                                •

                                <?= studioEscape(
                                    $student['mobile']
                                ) ?>

                            </div>

                        </div>

                        <div class="student-check">

                            <i class="fa-solid fa-check"></i>

                        </div>

                    </div>

                </label>

            <?php endforeach; ?>

            <div id="noStudentsFound"
                 class="text-center text-muted small p-3"
                 hidden>

                No matching students.

            </div>

        </div>

    </div>

    <div class="recipient-summary">

        <i class="fa-solid fa-users"></i>

        <strong id="recipientSummary">

            <?= $totalStudents ?> eligible students

        </strong>

    </div>

</section>

<!-- =====================================
     02. MESSAGE EDITOR
====================================== -->

<section class="editor-section glass">

    <div class="section-head">

        <div class="section-number">02</div>

        <div>

            <h2>Compose Notification</h2>

            <p>Write your title and message.</p>

        </div>

    </div>

    <label class="form-label"
           for="notificationTitle">

        Notification Title

    </label>

    <input

        type="text"

        name="title"

        id="notificationTitle"

        class="form-control"

        maxlength="150"

        placeholder="Enter notification title..."

        required

    >

    <div class="field-counter"
         id="titleCounter">

        0 / 150

    </div>

    <label class="form-label mt-3"
           for="notificationMessage">

        Notification Message

    </label>

    <textarea

        name="message"

        id="notificationMessage"

        class="form-control"

        maxlength="1000"

        placeholder="Write an important update..."

        required

    ></textarea>

    <div class="field-counter"
         id="messageCounter">

        0 / 1000

    </div>

</section>

<!-- =====================================
     03. ICON PICKER
====================================== -->

<section class="editor-section glass">

    <div class="section-head">

        <div class="section-number">03</div>

        <div>

            <h2>Notification Icon</h2>

            <p>Choose a suitable category icon.</p>

        </div>

    </div>

    <div class="icon-grid">

        <?php foreach ($icons as $icon => $label): ?>

        <label class="icon-choice">

            <input

                type="radio"

                name="icon"

                value="<?= studioEscape($icon) ?>"

                <?= $icon === 'fa-bell'
                    ? 'checked' : '' ?>

            >

            <div class="icon-choice-card">

                <i class="fa-solid <?= studioEscape(
                    $icon
                ) ?>"></i>

                <?= studioEscape($label) ?>

            </div>

        </label>

        <?php endforeach; ?>

    </div>

</section>

<!-- =====================================
     04. IMAGE UPLOAD
====================================== -->

<section class="editor-section glass">

    <div class="section-head">

        <div class="section-number">04</div>

        <div>

            <h2>Notification Media</h2>

            <p>Attach a photo or announcement poster.</p>

        </div>

        <span class="optional-label">Optional</span>

    </div>

    <input

        type="file"

        name="notification_photo"

        id="notificationPhoto"

        class="photo-file"

        accept="image/jpeg,image/png,image/webp"

        tabindex="-1"

    >

    <label for="notificationPhoto"
           class="photo-drop"
           id="photoDrop"
           tabindex="0">

        <div class="photo-drop-icon">

            <i class="fa-solid fa-cloud-arrow-up"></i>

        </div>

        <div class="photo-drop-title">

            Drag & Drop or Browse Photo

        </div>

        <div class="photo-hint">

            JPG, PNG, WebP • Maximum 5 MB

        </div>

    </label>

    <div class="photo-selected"
         id="photoSelected" hidden>

        <img id="selectedPhoto"
             alt="Selected notification image">

        <div class="photo-file-details">

            <span id="photoFileName"></span>

            <button type="button"
                    class="photo-remove"
                    id="removePhoto">

                <i class="fa-solid fa-trash"></i>

                Remove

            </button>

        </div>

    </div>

</section>

<!-- =====================================
     05. ACTION BUTTONS
====================================== -->

<section class="editor-section glass">

    <div class="section-head">

        <div class="section-number">05</div>

        <div>

            <h2>Action Buttons</h2>

            <p>Add up to four useful links.</p>

        </div>

        <span class="optional-label">Optional</span>

    </div>

    <?php for ($i = 1; $i <= 3; $i++): ?>

        <details class="action-card">

            <summary>

                Action Button <?= $i ?>

            </summary>

            <div class="action-fields">

                <div>

                    <label class="form-label">

                        Button Text

                    </label>

                    <input

                        type="text"

                        name="link<?= $i ?>_text"

                        class="form-control action-text"

                        maxlength="40"

                        placeholder="View Details"

                    >

                </div>

                <div>

                    <label class="form-label">

                        Destination URL

                    </label>

                    <input

                        type="url"

                        name="link<?= $i ?>_url"

                        class="form-control action-url"

                        maxlength="1000"

                        placeholder="https://..."

                    >

                </div>

            </div>

        </details>

    <?php endfor; ?>

    <div class="action-card primary-action-card">

        <div class="fw-bold small">

            <i class="fa-solid fa-arrow-up-right-from-square"></i>

            Main Action Button

        </div>

        <div class="action-fields">

            <div>

                <label class="form-label">

                    Button Text

                </label>

                <input

                    type="text"

                    name="main_button_text"

                    id="mainButtonText"

                    maxlength="40"

                    class="form-control"

                    placeholder="Open Now"

                >

            </div>

            <div>

                <label class="form-label">

                    Destination URL

                </label>

                <input

                    type="url"

                    name="main_button_url"

                    id="mainButtonUrl"

                    maxlength="1000"

                    class="form-control"

                    placeholder="https://..."

                >

            </div>

        </div>

    </div>

    <!-- PJMC SMART COUNTDOWN: Part 1C -->
    <div class="action-card primary-action-card" style="margin-top:14px">
        <div class="form-check form-switch mb-2">
            <input class="form-check-input" type="checkbox" role="switch"
                   name="timer_enabled" id="timerEnabled" value="1">
            <label class="form-check-label fw-bold" for="timerEnabled">
                <i class="fa-solid fa-clock"></i> Countdown Timer
            </label>
        </div>
        <div id="timerFields" hidden>
            <div class="action-fields">
                <div>
                    <label class="form-label" for="timerDate">End date (IST)</label>
                    <input class="form-control" type="date" name="timer_date" id="timerDate" disabled>
                </div>
                <div>
                    <label class="form-label" for="timerTime">End time (IST)</label>
                    <input class="form-control" type="time" name="timer_time" id="timerTime" disabled>
                </div>
            </div>
            <div class="action-fields mt-3">
                <div>
                    <label class="form-label" for="timerTextColor">Timer text color</label>
                    <div class="input-group">
                        <input class="form-control form-control-color" type="color" value="#FFFFFF"
                               data-timer-color="timerTextColor" aria-label="Pick timer text color" disabled>
                        <input class="form-control" type="text" name="timer_text_color" id="timerTextColor"
                               value="#FFFFFF" maxlength="7" pattern="#[0-9A-Fa-f]{6}" disabled>
                    </div>
                </div>
                <div>
                    <label class="form-label" for="timerBackground">Timer background</label>
                    <div class="input-group">
                        <input class="form-control form-control-color" type="color" value="#DC2626"
                               data-timer-color="timerBackground" aria-label="Pick timer background" disabled>
                        <input class="form-control" type="text" name="timer_background" id="timerBackground"
                               value="#DC2626" maxlength="7" pattern="#[0-9A-Fa-f]{6}" disabled>
                    </div>
                </div>
            </div>
            <hr>
            <div class="fw-bold small mb-3">After countdown</div>
            <div class="mb-3">
                <label class="form-label" for="timerFinalTitle">New title (optional)</label>
                <input class="form-control" name="timer_final_title" id="timerFinalTitle"
                       maxlength="150" placeholder="Keep original title" disabled>
            </div>
            <div class="mb-3">
                <label class="form-label" for="timerFinalMessage">New message (optional)</label>
                <textarea class="form-control" name="timer_final_message" id="timerFinalMessage"
                          rows="2" maxlength="1000" placeholder="Keep original message" disabled></textarea>
            </div>
            <div class="action-fields">
                <div>
                    <label class="form-label" for="timerFinalText">Button text</label>
                    <input class="form-control" name="timer_final_text" id="timerFinalText"
                           maxlength="60" placeholder="View Result" disabled>
                </div>
                <div>
                    <label class="form-label" for="timerFinalUrl">PJMC page URL</label>
                    <input class="form-control" type="url" name="timer_final_url" id="timerFinalUrl"
                           maxlength="1000" placeholder="https://shivamonline.gt.tc/student/..." disabled>
                </div>
            </div>
            <div class="action-fields mt-3">
                <div>
                    <label class="form-label" for="timerFinalTextColor">Button text color</label>
                    <div class="input-group">
                        <input class="form-control form-control-color" type="color" value="#FFFFFF"
                               data-timer-color="timerFinalTextColor" aria-label="Pick button text color" disabled>
                        <input class="form-control" name="timer_final_text_color" id="timerFinalTextColor"
                               value="#FFFFFF" maxlength="7" pattern="#[0-9A-Fa-f]{6}" disabled>
                    </div>
                </div>
                <div>
                    <label class="form-label" for="timerFinalBackground">Button background</label>
                    <div class="input-group">
                        <input class="form-control form-control-color" type="color" value="#15803D"
                               data-timer-color="timerFinalBackground" aria-label="Pick button background" disabled>
                        <input class="form-control" name="timer_final_background" id="timerFinalBackground"
                               value="#15803D" maxlength="7" pattern="#[0-9A-Fa-f]{6}" disabled>
                    </div>
                </div>
            </div>
            <div class="form-check mt-3">
                <input class="form-check-input" type="checkbox" name="timer_final_sound"
                       id="timerFinalSound" value="1" disabled>
                <label class="form-check-label" for="timerFinalSound">Alert again when completed</label>
            </div>
            <div class="mt-3">
                <label class="form-label" for="timerPreviewMode">Preview</label>
                <select class="form-select" id="timerPreviewMode" disabled>
                    <option value="running">Live countdown</option>
                    <option value="completed">Completed button</option>
                </select>
            </div>
            <div class="small text-muted mt-2" id="timerStageNotice">
                Timer testing: select exactly one student.
            </div>
        </div>
    </div>

</section>

<!-- =====================================
     SEND FOOTER
====================================== -->

<div class="editor-footer glass">

    <a href="index.php"
       class="studio-cancel">

        <i class="fa-solid fa-arrow-left"></i>

        Cancel

    </a>

    <button type="submit"
            id="sendButton"
            class="studio-send"
            <?= $loadError ? 'disabled' : '' ?>>

        <i class="fa-solid fa-paper-plane"></i>

        Send Notification

    </button>

</div>

</form>

</div>

<!-- =====================================
     LIVE PREVIEW COLUMN
====================================== -->

<aside class="preview-column">

    <div class="preview-panel glass">

        <div class="preview-header">

            <h3>

                <i class="fa-solid fa-mobile-screen-button"></i>

                Live Preview

            </h3>

            <span class="live-indicator">

                <span class="live-dot"></span>

                LIVE

            </span>

        </div>

        <div class="preview-switch">

            <button type="button"
                    class="active"
                    data-preview="app"
                    aria-pressed="true">

                In-App View

            </button>

            <button type="button"
                    data-preview="push"
                    aria-pressed="false">

                Push View

            </button>

        </div>

        <div class="preview-phone"
             id="previewPhone">

            <div class="preview-screen">

                <div class="preview-phone-status">

                    <span id="previewClock">12:00</span>

                    <span>

                        <i class="fa-solid fa-signal"></i>

                        <i class="fa-solid fa-wifi"></i>

                        <i class="fa-solid fa-battery-full"></i>

                    </span>

                </div>

                <div class="preview-phone-title"
                     id="previewScreenTitle">

                    NOTIFICATIONS

                </div>

                <div class="preview-notification">

                    <div class="preview-app">

                        <div class="preview-app-icon">

                            <i class="fa-solid fa-bell"
                               id="previewIcon"></i>

                        </div>

                        <span class="preview-app-name">

                            PJMC Student

                        </span>

                        <span class="preview-time">

                            Now

                        </span>

                    </div>

                    <div class="preview-notification-title"
                         id="previewTitle">

                        Notification Title

                    </div>

                    <div class="preview-notification-message"
                         id="previewMessage">

                        Your notification message will appear here.

                    </div>

                    <img class="preview-image"
                         id="previewImage"
                         alt="Notification preview"
                         hidden>

                    <div class="preview-actions"
                         id="previewActions"
                         hidden>

                    </div>

                    <div class="preview-main-button"
                         id="previewMainButton"
                         hidden>

                    </div>
                    <div class="preview-main-button"
                         id="previewTimerButton"
                         style="box-sizing:border-box;height:40px;padding:0 8px;line-height:40px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"
                         hidden></div>

                </div>

                <div class="phone-navigation"></div>

            </div>

        </div>

        <div class="preview-caption">

            Preview updates automatically as you type.
            Actual Android appearance may vary.

        </div>

    </div>

    <!-- DELIVERY SUMMARY -->

    <div class="preview-info glass">

        <div class="fw-bold small mb-2">

            <i class="fa-solid fa-chart-simple"></i>

            Notification Summary

        </div>

        <div class="preview-info-row">

            <span>Audience</span>

            <strong id="summaryAudience">

                All Students

            </strong>

        </div>

        <div class="preview-info-row">

            <span>Eligible Students</span>

            <strong id="summaryRecipients">

                <?= $totalStudents ?>

            </strong>

        </div>

        <div class="preview-info-row">

            <span>Photo</span>

            <strong id="summaryPhoto">

                Not added

            </strong>

        </div>

        <div class="preview-info-row">

            <span>Action Buttons</span>

            <strong id="summaryButtons">

                0 / 4

            </strong>

        </div>

        <div class="preview-info-row">

            <span>Visibility</span>

            <strong>5 Days</strong>

        </div>

    </div>

</aside>

</div>

<!-- =====================================
     SEND CONFIRMATION
====================================== -->

<dialog id="sendDialog"
        class="studio-dialog">

    <div class="dialog-icon">

        <i class="fa-solid fa-paper-plane"></i>

    </div>

    <h4 class="fw-bold">

        Send Notification?

    </h4>

    <p class="text-muted small"
       id="confirmationText">

    </p>

    <div class="dialog-buttons">

        <button type="button"
                class="small-tool"
                id="cancelSend">

            Cancel

        </button>

        <button type="button"
                class="studio-send"
                id="confirmSend">

            Send Now

        </button>

    </div>

</dialog>

</div>

</div>

<script src="notification_timer_studio.js"></script>

<script>

(function () {

    'use strict';

    const $ = id => document.getElementById(id);

    const form = $('notificationForm');

    const totalStudents = <?= $totalStudents ?>;

    const classInputs = Array.from(
        form.querySelectorAll('input[name="class[]"]')
    );

    const studentInputs = Array.from(
        form.querySelectorAll('input[name="student_id[]"]')
    );

    const studentItems = Array.from(
        document.querySelectorAll('.student-option')
    );

    let recipientCount = totalStudents;

    let currentAudience = 'All Students';

    let imageObjectUrl = null;

    let approved = false;

    let sending = false;

    let timerStudioReady = false;

    /* =====================================
       AUDIENCE MANAGEMENT
    ===================================== */

    function getSendType() {

        return form.querySelector(
            'input[name="send_type"]:checked'
        ).value;
    }

    function refreshAudience() {

        const type = getSendType();

        $('classBox').hidden = type !== 'class';

        $('studentBox').hidden = type !== 'student';

        classInputs.forEach(input => {

            input.disabled = type !== 'class';
        });

        studentInputs.forEach(input => {

            input.disabled = type !== 'student';
        });

        const selectedClasses = classInputs.filter(
            input => input.checked
        );

        const selectedStudents = studentInputs.filter(
            input => input.checked
        );

        $('selectedClassCount').textContent =
            selectedClasses.length + ' Classes Selected';

        $('selectedStudentCount').textContent =
            selectedStudents.length + ' Students Selected';

        if (type === 'class') {

            recipientCount = selectedClasses.reduce(

                (total, input) => total +
                    Number(input.dataset.count || 0),

                0
            );

            currentAudience = 'Selected Classes';

        } else if (type === 'student') {

            recipientCount = selectedStudents.length;

            currentAudience = 'Selected Students';

        } else {

            recipientCount = totalStudents;

            currentAudience = 'All Students';
        }

        $('recipientSummary').textContent =
            recipientCount + ' eligible students';

        $('summaryAudience').textContent =
            currentAudience;

        $('summaryRecipients').textContent =
            recipientCount;
    }

    form.querySelectorAll(
        'input[name="send_type"],' +
        'input[name="class[]"],' +
        'input[name="student_id[]"]'
    ).forEach(input => {

        input.addEventListener(
            'change',
            refreshAudience
        );
    });

    $('selectAllClasses').addEventListener(
        'click', () => {

            classInputs.forEach(input => {

                input.checked = true;
            });

            refreshAudience();
        }
    );

    $('clearClasses').addEventListener(
        'click', () => {

            classInputs.forEach(input => {

                input.checked = false;
            });

            refreshAudience();
        }
    );

    $('clearStudents').addEventListener(
        'click', () => {

            studentInputs.forEach(input => {

                input.checked = false;
            });

            refreshAudience();
        }
    );

    $('studentSearch').addEventListener(
        'input', function () {

            const query =
                this.value.toLowerCase().trim();

            let visibleCount = 0;

            studentItems.forEach(item => {

                const matches = item.textContent
                    .toLowerCase()
                    .includes(query);

                item.hidden = !matches;

                if (matches) {
                    visibleCount++;
                }
            });

            $('noStudentsFound').hidden =
                visibleCount !== 0;
        }
    );

    $('selectVisibleStudents').addEventListener(
        'click', () => {

            studentItems.forEach(item => {

                if (!item.hidden) {

                    item.querySelector(
                        'input'
                    ).checked = true;
                }
            });

            refreshAudience();
        }
    );

    /* =====================================
       ACTION BUTTON VALIDATION
    ===================================== */

    const actionPairs = [];

    for (let i = 1; i <= 3; i++) {

        actionPairs.push({

            text: form.elements[
                `link${i}_text`
            ],

            url: form.elements[
                `link${i}_url`
            ],

            label: `Action ${i}`
        });
    }

    actionPairs.push({

        text: $('mainButtonText'),

        url: $('mainButtonUrl'),

        label: 'Main Button'
    });

    function validHttpsUrl(value) {

        try {

            const url = new URL(value);

            return url.protocol === 'https:' &&
                !url.username &&
                !url.password &&
                Boolean(url.hostname);

        } catch (_) {

            return false;
        }
    }

    /* =====================================
       LIVE PREVIEW
    ===================================== */

    function refreshPreview() {

        const title =
            $('notificationTitle').value;

        const message =
            $('notificationMessage').value;

        $('previewTitle').textContent =
            title.trim() || 'Notification Title';

        $('previewMessage').textContent =
            message.trim() ||
            'Your notification message will appear here.';

        $('titleCounter').textContent =
            title.length + ' / 150';

        $('messageCounter').textContent =
            message.length + ' / 1000';

        const selectedIcon = form.querySelector(
            'input[name="icon"]:checked'
        );

        $('previewIcon').className =
            'fa-solid ' +
            (selectedIcon
                ? selectedIcon.value
                : 'fa-bell');

        const container = $('previewActions');

        container.replaceChildren();

        let buttonCount = 0;

        actionPairs.slice(0,3).forEach(pair => {

            const text = pair.text.value.trim();

            const url = pair.url.value.trim();

            if (text && validHttpsUrl(url)) {

                const button =
                    document.createElement('div');

                button.className = 'preview-action';

                button.textContent = text;

                container.appendChild(button);

                buttonCount++;
            }
        });

        container.hidden = buttonCount === 0;

        const mainText =
            $('mainButtonText').value.trim();

        const mainUrl =
            $('mainButtonUrl').value.trim();

        const hasMain =
            mainText && validHttpsUrl(mainUrl);

        $('previewMainButton').hidden = !hasMain;

        $('previewMainButton').textContent =
            mainText;

        if (hasMain) {
            buttonCount++;
        }

        // PJMC Timer occupies the existing main-button slot.
        if ($('timerEnabled').checked) {
            $('previewMainButton').hidden = true;
            buttonCount = container.childElementCount + 1;
        }
        refreshTimerCopy();

        $('summaryButtons').textContent =
            buttonCount + ' / 4';
    }

    form.addEventListener(
        'input',
        refreshPreview
    );

    form.addEventListener(
        'change',
        refreshPreview
    );

    document.querySelectorAll(
        '[data-preview]'
    ).forEach(button => {

        button.addEventListener('click', () => {

            document.querySelectorAll(
                '[data-preview]'
            ).forEach(item => {

                item.classList.toggle(
                    'active',
                    item === button
                );

                item.setAttribute(
                    'aria-pressed',
                    String(item === button)
                );
            });

            const pushMode =
                button.dataset.preview === 'push';

            $('previewPhone').classList.toggle(
                'push-mode',
                pushMode
            );

            $('previewScreenTitle').textContent =
                pushMode
                ? 'NOTIFICATION SHADE'
                : 'NOTIFICATIONS';
        });
    });

    $('previewClock').textContent =
        new Date().toLocaleTimeString(
            'en-IN',
            {
                hour: '2-digit',
                minute: '2-digit',
                hour12: false,
                timeZone: 'Asia/Kolkata'
            }
        );

    /* =====================================
       PHOTO MANAGEMENT
    ===================================== */

    const photoInput = $('notificationPhoto');

    const photoDrop = $('photoDrop');

    function clearPhoto() {

        if (imageObjectUrl) {

            URL.revokeObjectURL(imageObjectUrl);

            imageObjectUrl = null;
        }

        photoInput.value = '';

        $('selectedPhoto').removeAttribute('src');

        $('previewImage').removeAttribute('src');

        $('photoSelected').hidden = true;

        $('previewImage').hidden = true;

        $('summaryPhoto').textContent =
            'Not added';

        $('photoFileName').textContent = '';
    }

    function refreshPhoto() {

        const file = photoInput.files[0];

        if (!file) {

            clearPhoto();

            return;
        }

        const allowedTypes = [

            'image/jpeg',

            'image/png',

            'image/webp'
        ];

        if (
            !allowedTypes.includes(file.type) ||
            file.size === 0 ||
            file.size > 5 * 1024 * 1024
        ) {

            alert(
                'Select a valid JPG, PNG or WebP photo up to 5 MB.'
            );

            clearPhoto();

            return;
        }

        if (imageObjectUrl) {

            URL.revokeObjectURL(imageObjectUrl);
        }

        imageObjectUrl =
            URL.createObjectURL(file);

        $('selectedPhoto').src = imageObjectUrl;

        $('previewImage').src = imageObjectUrl;

        $('photoSelected').hidden = false;

        $('previewImage').hidden = false;

        $('photoFileName').textContent =

            file.name + ' • ' +

            (file.size / 1024).toFixed(1) +

            ' KB';

        $('summaryPhoto').textContent =
            'Attached';
    }

    photoInput.addEventListener(
        'change',
        refreshPhoto
    );

    $('removePhoto').addEventListener(
        'click',
        clearPhoto
    );

    photoDrop.addEventListener(
        'keydown',
        event => {

            if (
                event.key === 'Enter' ||
                event.key === ' '
            ) {

                event.preventDefault();

                photoInput.click();
            }
        }
    );

    ['dragenter','dragover'].forEach(type => {

        photoDrop.addEventListener(type, event => {

            event.preventDefault();

            photoDrop.classList.add('dragging');
        });
    });

    ['dragleave','drop'].forEach(type => {

        photoDrop.addEventListener(type, event => {

            event.preventDefault();

            photoDrop.classList.remove('dragging');
        });
    });

    photoDrop.addEventListener(
        'drop',
        event => {

            const files = event.dataTransfer.files;

            if (!files.length) {
                return;
            }

            try {

                const transfer = new DataTransfer();

                transfer.items.add(files[0]);

                photoInput.files = transfer.files;

                refreshPhoto();

            } catch (_) {

                alert(
                    'Please use Browse Photo to select your image.'
                );
            }
        }
    );

    /* =====================================
       FINAL FORM VALIDATION
    ===================================== */

    function validateCountdown(type) {
        if (!$('timerEnabled').checked) return true;
        if (!timerStudioReady) {
            alert('Countdown is unavailable. Reload this page.');
            return false;
        }
        if (type !== 'student' || studentInputs.filter(input => input.checked && !input.disabled).length !== 1) {
            alert('Countdown test: select exactly one student.');
            return false;
        }
        const now = Math.floor(Date.now() / 1000);
        const end = timerStudioApi.toEpoch($('timerDate').value, $('timerTime').value);
        if (!Number.isSafeInteger(end) || end <= now || end >= now + 432000) {
            alert('Choose a future end time within the next 5 days (IST).');
            $('timerDate').focus();
            return false;
        }
        if (!$('timerFinalText').value.trim()) {
            alert('Enter the final button text.');
            $('timerFinalText').focus();
            return false;
        }
        const raw = $('timerFinalUrl').value.trim();
        if (!validHttpsUrl(raw) || new URL(raw).hostname !== 'shivamonline.gt.tc' ||
            (new URL(raw).port && new URL(raw).port !== '443')) {
            alert('Enter a PJMC HTTPS page URL.');
            $('timerFinalUrl').focus();
            return false;
        }
        return true;
    }

    function validateForm() {
        refreshAudience();
        const type = getSendType();
        if (!validateCountdown(type)) return false;

        if (
            !$('notificationTitle').value.trim() ||
            !$('notificationMessage').value.trim()
        ) {

            alert('Title and message are required.');

            return false;
        }

        if (
            type === 'class' &&
            !classInputs.some(input => input.checked)
        ) {

            alert('Please select at least one class.');

            return false;
        }

        if (
            type === 'student' &&
            !studentInputs.some(input => input.checked)
        ) {

            alert('Please select at least one student.');

            return false;
        }

        for (const pair of actionPairs) {

            const text = pair.text.value.trim();

            const url = pair.url.value.trim();

            if (!text && !url) {
                continue;
            }

            if (!text || !url || !validHttpsUrl(url)) {

                const details =
                    pair.text.closest('details');

                if (details) {

                    details.open = true;
                }

                alert(
                    pair.label +
                    ': Enter button text and a valid HTTPS URL.'
                );

                (!text ? pair.text : pair.url).focus();

                return false;
            }
        }

        return true;
    }

    /* =====================================
       CONFIRM SEND
    ===================================== */

    const dialog = $('sendDialog');

    form.addEventListener('submit', event => {

        if (sending) {

            event.preventDefault();

            return;
        }

        if (!validateForm()) {

            event.preventDefault();

            approved = false;

            return;
        }

        if (approved) {

            sending = true;

            $('sendButton').disabled = true;

            $('sendButton').textContent =
                'Sending Notification...';

            return;
        }

        event.preventDefault();

        const message =

            'Send this notification to ' +

            currentAudience +

            ' (' + recipientCount +

            ' currently eligible students)?';

        $('confirmationText').textContent = message;

        if (typeof dialog.showModal === 'function') {

            dialog.showModal();

        } else if (window.confirm(message)) {

            approved = true;

            form.requestSubmit();
        }
    });

    $('cancelSend').addEventListener(
        'click', () => {

            approved = false;

            dialog.close();
        }
    );

    $('confirmSend').addEventListener(
        'click', () => {

            dialog.close();

            approved = true;

            form.requestSubmit();
        }
    );

    dialog.addEventListener(
        'cancel', () => {

            approved = false;
        }
    );

    /* Open collapsed action fields if URL is invalid */

    form.addEventListener(
        'invalid', event => {

            const details =
                event.target.closest('details');

            if (details) {

                details.open = true;
            }

            approved = false;

        }, true
    );

    window.addEventListener(
        'pageshow', event => {

            if (event.persisted) {

                approved = false;

                sending = false;

                $('sendButton').disabled =
                    <?= $loadError ? 'true' : 'false' ?>;

                $('sendButton').textContent =
                    'Send Notification';
            }
        }
    );

    // PJMC SMART COUNTDOWN PREVIEW
    function refreshTimerCopy() {
        const title = $('notificationTitle').value.trim() || 'Notification Title';
        const message = $('notificationMessage').value.trim() ||
            'Your notification message will appear here.';
        const studio = window.PjmcTimerStudio;
        const enabled = $('timerEnabled').checked;
        const end = studio && enabled ? studio.toEpoch($('timerDate').value, $('timerTime').value) : null;
        const completed = enabled && ($('timerPreviewMode').value === 'completed' ||
            (end !== null && end <= Math.floor(Date.now() / 1000)));
        $('previewTitle').textContent = completed ? $('timerFinalTitle').value.trim() || title : title;
        $('previewMessage').textContent = completed ? $('timerFinalMessage').value.trim() || message : message;
    }

    function syncTimerControls() {
        const enabled = $('timerEnabled').checked;
        $('timerFields').hidden = !enabled;
        $('timerFields').querySelectorAll('input,textarea,select').forEach(node => {
            node.disabled = !enabled;
        });
    }

    const timerCheckbox = $('timerEnabled');
    const timerStudioApi = window.PjmcTimerStudio;
    if (timerStudioApi) {
        form.addEventListener('input', event => {
            const target = event.target;
            if (target.dataset.timerColor) {
                $(target.dataset.timerColor).value = target.value.toUpperCase();
            } else if (target.id && /^#[0-9a-f]{6}$/i.test(target.value || '')) {
                $('timerFields').querySelectorAll('[data-timer-color]').forEach(picker => {
                    if (picker.dataset.timerColor === target.id) picker.value = target.value;
                });
            }
            if (target === timerCheckbox) syncTimerControls();
            refreshTimerCopy();
        });
        form.addEventListener('change', event => {
            if (event.target === timerCheckbox) syncTimerControls();
            refreshTimerCopy();
        });
        syncTimerControls();
        const timerStudio = timerStudioApi.mount(form, {
            panel: $('timerFields'),
            preview: $('previewTimerButton'),
            mode: $('timerPreviewMode')
        });
        if (timerStudio) {
            timerStudioReady = true;
            const timerCopyTick = setInterval(() => {
                if (!document.hidden && timerCheckbox.checked) refreshTimerCopy();
            }, 1000);
            window.addEventListener('pagehide', event => {
                if (!event.persisted) {
                    clearInterval(timerCopyTick);
                    timerStudio.destroy();
                }
            });
        } else {
            timerCheckbox.checked = false;
            timerCheckbox.disabled = true;
            syncTimerControls();
        }
    } else {
        timerCheckbox.checked = false;
        timerCheckbox.disabled = true;
        syncTimerControls();
    }

    refreshAudience();

    refreshPreview();

})();

</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
