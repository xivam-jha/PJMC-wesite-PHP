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

try {
    $stmt = $conn->prepare("SELECT poster, video, voice FROM dashboard_video_offers WHERE id = ?");
    $stmt->execute([$id]);
    $offer = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$offer) {
        throw new RuntimeException('Offer नहीं मिला.');
    }

    $delete = $conn->prepare("DELETE FROM dashboard_video_offers WHERE id = ?");
    $delete->execute([$id]);

    deleteVideoOfferFile('poster', $offer['poster'] ?? null);
    deleteVideoOfferFile('video', $offer['video'] ?? null);
    deleteVideoOfferFile('voice', $offer['voice'] ?? null);

    flash('success', 'Offer Video delete हो गया.');
} catch (Throwable $e) {
    flash('danger', 'Delete failed: ' . $e->getMessage());
}

redirectVideoOffer('index.php');
