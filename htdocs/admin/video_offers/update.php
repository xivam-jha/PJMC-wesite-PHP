<?php
require_once __DIR__ . '/_bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectVideoOffer('index.php');
}

verifyVideoOfferCsrf($_POST['csrf_token'] ?? null);

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    flash('danger', 'Invalid offer ID.');
    redirectVideoOffer('index.php');
}

$stmt = $conn->prepare("SELECT * FROM dashboard_video_offers WHERE id = ?");
$stmt->execute([$id]);
$old = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$old) {
    flash('danger', 'Offer नहीं मिला.');
    redirectVideoOffer('index.php');
}

$newFiles = ['poster' => null, 'video' => null, 'voice' => null];

try {
    $title = trim((string)($_POST['title'] ?? ''));
    $description = trim((string)($_POST['description'] ?? ''));
    $targetType = (string)($_POST['target_type'] ?? 'all');
    $displayDelay = (int)($_POST['display_delay_seconds'] ?? 10);
    $frequencyType = (string)($_POST['frequency_type'] ?? 'daily');
    $frequencyValue = ($_POST['frequency_value'] ?? '') !== ''
        ? (int)$_POST['frequency_value']
        : null;
    $displayOrder = (int)($_POST['display_order'] ?? 0);
    $isActive = isset($_POST['is_active']) ? 1 : 0;

    if ($title === '') {
        throw new RuntimeException('Offer Title जरूरी है.');
    }

    if (!in_array($targetType, ['all', 'class', 'student'], true)) {
        throw new RuntimeException('Invalid target selection.');
    }

    if (!in_array($frequencyType, ['every_login', 'once', 'daily', 'every_hours'], true)) {
        throw new RuntimeException('Invalid frequency selection.');
    }

    if ($displayDelay < 0 || $displayDelay > 600) {
        throw new RuntimeException('Display delay 0 से 600 seconds के बीच रखें.');
    }

    if ($displayOrder < 0 || $displayOrder > 9999) {
        throw new RuntimeException('Display order invalid है.');
    }

    if ($frequencyType === 'every_hours') {
        if ($frequencyValue === null || $frequencyValue < 1 || $frequencyValue > 720) {
            throw new RuntimeException('Every X Hours के लिए 1 से 720 hours दें.');
        }
    } else {
        $frequencyValue = null;
    }

    $showFrom = datetimeToDb($_POST['show_from'] ?? null);
    $showUntil = datetimeToDb($_POST['show_until'] ?? null);

    if ($showFrom && $showUntil && strtotime($showUntil) < strtotime($showFrom)) {
        throw new RuntimeException('Show Until, Show From से बाद का होना चाहिए.');
    }

    $targetValue = null;

    if ($targetType === 'class') {
        $classes = $_POST['classes'] ?? [];
        if (!is_array($classes) || !$classes) {
            throw new RuntimeException('कम-से-कम एक class select करें.');
        }

        $classes = array_values(array_unique(array_map(
            static fn($v) => (string)(int)$v,
            array_filter($classes, static fn($v) => (string)$v !== '')
        )));

        foreach ($classes as $class) {
            if ((int)$class < 1 || (int)$class > 12) {
                throw new RuntimeException('Invalid class selected.');
            }
        }

        sort($classes, SORT_NATURAL);
        $targetValue = json_encode($classes, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    if ($targetType === 'student') {
        $students = $_POST['students'] ?? [];
        if (!is_array($students) || !$students) {
            throw new RuntimeException('कम-से-कम एक student select करें.');
        }

        $students = array_values(array_unique(array_map(
            static fn($v) => (string)(int)$v,
            array_filter($students, static fn($v) => ctype_digit((string)$v) && (int)$v > 0)
        )));

        if (!$students) {
            throw new RuntimeException('Selected student list invalid है.');
        }

        $placeholders = implode(',', array_fill(0, count($students), '?'));
        $verifyStmt = $conn->prepare("SELECT COUNT(*) FROM students WHERE id IN ($placeholders)");
        $verifyStmt->execute(array_map('intval', $students));

        if ((int)$verifyStmt->fetchColumn() !== count($students)) {
            throw new RuntimeException('Selected student list में invalid student मिला.');
        }

        $targetValue = json_encode($students, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    $poster = (string)$old['poster'];
    $video = (string)$old['video'];
    $voice = $old['voice'] !== null ? (string)$old['voice'] : null;

    if (!empty($_FILES['poster']['name'])) {
        $newFiles['poster'] = storeUploadedFile($_FILES['poster'], 'poster', true);
        $poster = $newFiles['poster'];
    }

    if (!empty($_FILES['video']['name'])) {
        $newFiles['video'] = storeUploadedFile($_FILES['video'], 'video', true);
        $video = $newFiles['video'];
    }

    if (isset($_FILES['voice']) && !empty($_FILES['voice']['name'])) {
        $newFiles['voice'] = storeUploadedFile($_FILES['voice'], 'voice', true);
        $voice = $newFiles['voice'];
    }

    if (!empty($_POST['remove_voice'])) {
        $voice = null;
    }

    $update = $conn->prepare("
        UPDATE dashboard_video_offers
        SET
            title = ?,
            description = ?,
            poster = ?,
            video = ?,
            voice = ?,
            target_type = ?,
            target_value = ?,
            show_from = ?,
            show_until = ?,
            display_delay_seconds = ?,
            frequency_type = ?,
            frequency_value = ?,
            display_order = ?,
            is_active = ?
        WHERE id = ?
    ");

    $update->execute([
        $title,
        $description !== '' ? $description : null,
        $poster,
        $video,
        $voice,
        $targetType,
        $targetValue,
        $showFrom,
        $showUntil,
        $displayDelay,
        $frequencyType,
        $frequencyValue,
        $displayOrder,
        $isActive,
        $id
    ]);

    if ($newFiles['poster'] && $newFiles['poster'] !== $old['poster']) {
        deleteVideoOfferFile('poster', $old['poster']);
    }
    if ($newFiles['video'] && $newFiles['video'] !== $old['video']) {
        deleteVideoOfferFile('video', $old['video']);
    }
    if ($newFiles['voice'] && $newFiles['voice'] !== $old['voice']) {
        deleteVideoOfferFile('voice', $old['voice']);
    }
    if (!empty($_POST['remove_voice']) && empty($newFiles['voice']) && !empty($old['voice'])) {
        deleteVideoOfferFile('voice', $old['voice']);
    }

    flash('success', 'Offer Video successfully update हो गया.');
    redirectVideoOffer('index.php');

} catch (Throwable $e) {
    foreach ($newFiles as $kind => $name) {
        if ($name) {
            deleteVideoOfferFile($kind, $name);
        }
    }

    flash('danger', $e->getMessage());
    redirectVideoOffer('edit.php?id=' . $id);
}
