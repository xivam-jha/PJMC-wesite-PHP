<?php
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');

if (session_status() === PHP_SESSION_NONE) {
    session_name('PJMC_STUDENT_SESSION');
    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 30,
        'path' => '/',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

require_once __DIR__ . '/../config.php';
date_default_timezone_set('Asia/Kolkata');

header('Cache-Control: no-store');

function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

$studentId = (int)($_SESSION['student_id'] ?? 0);
$checks = [];
$offers = [];
$viewTableOk = false;
$dbOfferTableOk = false;

if ($studentId > 0) {
    try {
        $conn->exec("SET time_zone = '+05:30'");
        $checks[] = ['Student session', 'OK (ID ' . $studentId . ')', 'success'];

        $s = $conn->prepare("SELECT id, student_name, class FROM students WHERE id=? LIMIT 1");
        $s->execute([$studentId]);
        $student = $s->fetch(PDO::FETCH_ASSOC);
        $checks[] = ['Student record', $student ? 'OK — ' . $student['student_name'] : 'NOT FOUND', $student ? 'success' : 'danger'];

        try {
            $conn->query("SELECT 1 FROM dashboard_video_offers LIMIT 1");
            $dbOfferTableOk = true;
            $checks[] = ['dashboard_video_offers table', 'OK', 'success'];

            $stmt = $conn->query("
                SELECT id,title,target_type,target_value,show_from,show_until,
                       display_delay_seconds,frequency_type,frequency_value,is_active,
                       poster,video
                FROM dashboard_video_offers
                ORDER BY display_order ASC,id DESC
            ");
            $offers = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch(Throwable $e) {
            $checks[] = ['dashboard_video_offers table', 'ERROR: '.$e->getMessage(), 'danger'];
        }

        try {
            $conn->exec("
                CREATE TABLE IF NOT EXISTS dashboard_video_offer_views (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    offer_id INT UNSIGNED NOT NULL,
                    student_id INT NOT NULL,
                    login_key VARCHAR(128) NULL,
                    shown_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    played_at DATETIME NULL,
                    completed_at DATETIME NULL,
                    closed_at DATETIME NULL,
                    PRIMARY KEY (id),
                    KEY idx_offer_student (offer_id, student_id),
                    KEY idx_student_offer (student_id, offer_id),
                    KEY idx_student_shown (student_id, shown_at),
                    KEY idx_login_offer (login_key, offer_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
            $viewTableOk = true;
            $checks[] = ['dashboard_video_offer_views table', 'OK', 'success'];
        } catch(Throwable $e) {
            $checks[] = ['dashboard_video_offer_views table', 'ERROR: '.$e->getMessage(), 'danger'];
        }

    } catch(Throwable $e) {
        $checks[] = ['Database', 'ERROR: '.$e->getMessage(), 'danger'];
    }
} else {
    $checks[] = ['Student session', 'NOT LOGGED IN', 'danger'];
}

$now = date('Y-m-d H:i:s');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>PJMC Video Offer Diagnostic</title>
<style>
body{font-family:Arial,sans-serif;background:#eef2f7;padding:20px;color:#172033}
.box{max-width:900px;margin:0 auto;background:#fff;border-radius:18px;padding:20px;box-shadow:0 12px 35px rgba(15,23,42,.10)}
h2{margin-top:0}
table{width:100%;border-collapse:collapse}
td,th{padding:10px;border-bottom:1px solid #e5e7eb;text-align:left;vertical-align:top}
.success{color:#15803d;font-weight:700}.danger{color:#b91c1c;font-weight:700}.muted{color:#64748b}
.offer{margin:12px 0;padding:14px;border-radius:14px;background:#f8fafc}
code{word-break:break-all}
</style>
</head>
<body>
<div class="box">
<h2>🎬 PJMC Video Offer Diagnostic</h2>
<p class="muted">Server time: <?=h($now)?> · Student ID: <?=h($studentId)?></p>

<table>
<tr><th>Check</th><th>Result</th></tr>
<?php foreach($checks as $c): ?>
<tr><td><?=h($c[0])?></td><td class="<?=h($c[2])?>"><?=h($c[1])?></td></tr>
<?php endforeach; ?>
</table>

<h3>All Offers in Database</h3>
<?php if(!$offers): ?>
<p class="danger">No offer records found.</p>
<?php else: ?>
<?php foreach($offers as $o): ?>
<div class="offer">
<strong>#<?=h($o['id'])?> — <?=h($o['title'])?></strong><br>
Active: <?=h($o['is_active'])?> |
Target: <?=h($o['target_type'])?> <?=h($o['target_value'])?><br>
From: <?=h($o['show_from'] ?: 'NULL')?> |
Until: <?=h($o['show_until'] ?: 'NULL')?><br>
Delay: <?=h($o['display_delay_seconds'])?> sec |
Frequency: <?=h($o['frequency_type'])?> <?=h($o['frequency_value'])?><br>
Poster: <?=h($o['poster'])?><br>
Video: <?=h($o['video'])?>
</div>
<?php endforeach; ?>
<?php endif; ?>

<p class="muted">
इस page का screenshot भेजने पर तुरंत पता चल जाएगा कि समस्या
session, database, schedule, offer record या files में कहाँ है।
</p>
</div>
</body>
</html>
