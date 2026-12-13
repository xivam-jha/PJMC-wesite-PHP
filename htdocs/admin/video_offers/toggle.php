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
    $stmt = $conn->prepare("
        UPDATE dashboard_video_offers
        SET is_active = IF(is_active = 1, 0, 1)
        WHERE id = ?
    ");
    $stmt->execute([$id]);

    flash('success', 'Offer status update हो गया.');
} catch (Throwable $e) {
    flash('danger', 'Status update failed: ' . $e->getMessage());
}

redirectVideoOffer('index.php');
