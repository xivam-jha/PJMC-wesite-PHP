<?php

/* =========================================================
   PJMC NOTIFICATION EDIT SYSTEM
   WEB + NATIVE NOTIFICATION SYNC
   GLASS VIEW ADMIN UI
========================================================= */

error_reporting(E_ALL);
ini_set('display_errors', '0');

session_start();

if (empty($_SESSION['admin_id'])) {
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . '/../../config.php';
define('PJMC_NOTIFICATION_PUSH_INTERNAL', true);
require_once __DIR__ . '/notification_push_sync.php';
require_once __DIR__ . '/firebase_notification.php';

// Pilot activation: existing single-student notifications only.
const PJMC_COUNTDOWN_EDIT_ENABLED = true;
const PJMC_COUNTDOWN_SINGLE_STUDENT_TEST = true;

function neUrl($v): bool {
    if (!is_string($v) || !filter_var($v, FILTER_VALIDATE_URL)) return false;
    $p = parse_url($v);
    return $p && strtolower($p['scheme'] ?? '') === 'https' && !empty($p['host']) && !isset($p['user'], $p['pass']) && !isset($p['user']) && !isset($p['pass']);
}
function neLinks($raw): array {
    $raw = trim((string)$raw);
    $j = json_decode($raw, true);
    $actions = []; $main = null;
    if (is_array($j)) {
        foreach (array_slice(is_array($j['actions'] ?? null) ? $j['actions'] : [], 0, 3) as $a) {
            if (is_array($a) && neUrl($a['url'] ?? null) && trim((string)($a['text'] ?? '')) !== '') $actions[] = ['text'=>(string)$a['text'], 'url'=>$a['url']];
        }
        $b = $j['main_button'] ?? null;
        if (is_array($b) && neUrl($b['url'] ?? null) && trim((string)($b['text'] ?? '')) !== '') $main = ['text'=>(string)$b['text'], 'url'=>$b['url']];
    } elseif (neUrl($raw)) { $main = ['text'=>'Open', 'url'=>$raw]; }
    return [$actions,$main];
}
function neFetch(PDO $conn, int $id, bool $lock = false): ?array {
    $s = $conn->prepare("SELECT n.*, UNIX_TIMESTAMP(n.created_at) AS created_unix,
        UNIX_TIMESTAMP(COALESCE(n.updated_at,n.created_at)) AS updated_unix,
        UNIX_TIMESTAMP(LEAST(COALESCE(n.expires_at, DATE_ADD(n.created_at, INTERVAL 5 DAY)), DATE_ADD(n.created_at, INTERVAL 5 DAY))) AS expires_unix
        FROM notifications n WHERE n.id=? AND n.deleted_at IS NULL" . ($lock ? ' FOR UPDATE' : ''));
    $s->execute([$id]); $r=$s->fetch(PDO::FETCH_ASSOC); $s->closeCursor(); return $r ?: null;
}
/* Keep original send-time recipients. Legacy rows without outbox entries use the current audience. */
function neQueue(PDO $conn, array $row): int {
    $id=(int)$row['id'];
    $s=$conn->prepare('SELECT student_id, operation FROM notification_firestore_outbox WHERE notification_id=? ORDER BY student_id FOR UPDATE');
    $s->execute([$id]); $existing=$s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor();
    if ($existing) {
        $u=$conn->prepare("UPDATE notification_firestore_outbox SET push_target_revision=revision+1, push_attempts=0, revision=revision+1, attempts=0, last_error=NULL, queued_at=NOW() WHERE notification_id=? AND operation='upsert'");
        $u->execute([$id]); return $u->rowCount();
    }
    $s=$conn->prepare('SELECT id FROM students WHERE (? IS NULL OR id=?) AND (? IS NULL OR FIND_IN_SET(class, ?) > 0) ORDER BY id');
    $s->execute([$row['student_id'],$row['student_id'],$row['class'],$row['class']]); $ids=$s->fetchAll(PDO::FETCH_COLUMN); $s->closeCursor();
    $q=$conn->prepare("INSERT INTO notification_firestore_outbox (notification_id,student_id,operation,revision,applied_revision,push_target_revision) VALUES (?,?,'upsert',1,0,1)");
    foreach ($ids as $sid) $q->execute([$id,(int)$sid]);
    return count($ids);
}
/* SMART COUNTDOWN — Part 1E */
function neTimerFromLink(string $link): ?array {
    $decoded = json_decode($link, true);
    if (!is_array($decoded) || !isset($decoded['timer'])) return null;
    require_once __DIR__ . '/notification_timer_helper.php';
    return pjmcTimerFromLink($link);
}
function neTimerFingerprint(?array $timer): string {
    return hash('sha256', json_encode($timer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
}
function neEditTimerFromPost(array $post, array $locked): ?array {
    $old = neTimerFromLink((string)($locked['link'] ?? ''));
    $ready = $post['timer_form_ready'] ?? '';
    $enabled = $post['timer_enabled'] ?? '0';
    if (!in_array($enabled, ['0', '1'], true)) {
        throw new InvalidArgumentException('Invalid timer option.');
    }
    if (!PJMC_COUNTDOWN_EDIT_ENABLED && ($old !== null || $enabled === '1')) {
        throw new InvalidArgumentException('Countdown editing is not enabled yet.');
    }
    // Missing script/form marker must never silently remove a saved timer.
    if ($ready !== '1') {
        if ($enabled === '1') throw new InvalidArgumentException('Reload the countdown editor.');
        return $old;
    }
    $fingerprint = $post['timer_original_hash'] ?? '';
    if (!is_string($fingerprint) || !hash_equals(neTimerFingerprint($old), $fingerprint)) {
        throw new InvalidArgumentException('Countdown changed. Reload the notification and try again.');
    }
    if ($enabled === '0') return null;
    require_once __DIR__ . '/notification_timer_helper.php';
    $read = static function (string $key, string $default = '') use ($post): string {
        $v = $post[$key] ?? $default;
        if (!is_string($v)) throw new InvalidArgumentException('Invalid timer field.');
        return trim($v);
    };
    $timer = pjmcTimerNormalize([
        'version' => 1, 'enabled' => true,
        'end_at' => pjmcTimerIstTimestamp($read('timer_date'), $read('timer_time')),
        'text_color' => $read('timer_text_color', '#FFFFFF'),
        'background_color' => $read('timer_background', '#DC2626'),
        'completion' => [
            'title' => $read('timer_final_title'), 'message' => $read('timer_final_message'),
            'text' => $read('timer_final_text'), 'url' => $read('timer_final_url'),
            'text_color' => $read('timer_final_text_color', '#FFFFFF'),
            'background_color' => $read('timer_final_background', '#15803D'),
            'sound' => pjmcTimerBool($post['timer_final_sound'] ?? false)
        ]
    ]);
    if ($timer === null) throw new InvalidArgumentException('Invalid timer configuration.');
    $parts = parse_url($timer['completion']['url']);
    if (strtolower($parts['host'] ?? '') !== 'shivamonline.gt.tc' ||
        (isset($parts['port']) && (int)$parts['port'] !== 443)) {
        throw new InvalidArgumentException('Enter a PJMC HTTPS page URL.');
    }
    $unchanged = $old !== null && $timer['end_at'] === $old['end_at'];
    pjmcTimerValidateWindow($timer, (int)$locked['created_unix'], (int)$locked['expires_unix'], $unchanged);
    return $timer;
}
function neTimerCheckCapacity(PDO $conn, string $link): void {
    $q = $conn->prepare("SELECT CHARACTER_MAXIMUM_LENGTH AS chars, CHARACTER_OCTET_LENGTH AS bytes
        FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?");
    $q->execute(['notifications','link']);
    $row = $q->fetch(PDO::FETCH_ASSOC); $q->closeCursor();
    $chars = preg_match_all('/./us', $link);
    if (!$row || $chars === false || (int)$row['chars'] < $chars || (int)$row['bytes'] < strlen($link)) {
        throw new InvalidArgumentException('Notification link column capacity must be increased before timer sending.');
    }
}
function neTimerCheckPushSize(array $row, string $title, string $message, string $link, string $image): void {
    // Match retry push structure; reserve room for maximum recipient IDs and revision.
    $data = ['event'=>'notification_update','type'=>'admin_notification',
        'notification_id'=>(string)$row['id'],'student_id'=>(string)PHP_INT_MAX,
        'revision'=>(string)PHP_INT_MAX,'title'=>$title,'message'=>$message,
        'link'=>$link,'image_url'=>$image,'created_unix'=>(string)$row['created_unix'],
        'expires_unix'=>(string)$row['expires_unix']];
    if (strlen(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)) > 3200) {
        throw new InvalidArgumentException('Timer notification is too large. Shorten the message or links.');
    }
}

function neFields(array $r): array {
    [$actions,$main]=neLinks($r['link'] ?? '');
    $timer = neTimerFromLink((string)($r['link'] ?? ''));
    $timerField = ['nullValue'=>null];
    if ($timer !== null) {
        pjmcTimerValidateWindow($timer, (int)$r['created_unix'], (int)$r['expires_unix'], true);
        $timerField = pjmcTimerFirestoreValue($timer);
    }
    $str=static function($v){return ['stringValue'=>(string)($v ?? '')];};
    $ts=static function($v){if ((int)$v<=0) throw new RuntimeException('Invalid timestamp.'); return ['timestampValue'=>gmdate('Y-m-d\TH:i:s\Z',(int)$v)];};
    $map=static function($a) use ($str){return ['mapValue'=>['fields'=>['text'=>$str($a['text']),'url'=>$str($a['url'])]]];};
    return ['id'=>['integerValue'=>(string)$r['id']], 'title'=>$str($r['title']), 'titleHi'=>$str($r['title_hi']??''),
        'message'=>$str($r['message']), 'messageHi'=>$str($r['message_hi']??''), 'type'=>$str(($r['type']??'') ?: 'general'),
        'icon'=>$str(($r['icon']??'') ?: 'fa-bell'), 'imageUrl'=>$str($r['image_url']??''),
        'actions'=>['arrayValue'=>['values'=>array_map($map,$actions)]], 'mainButton'=>$main===null ? ['nullValue'=>null] : $map($main),
        'timer'=>$timerField,
        'createdAt'=>$ts($r['created_unix']), 'updatedAt'=>$ts($r['updated_unix']), 'expiresAt'=>$ts($r['expires_unix'])];
}
/* Use conditional writes. Existing Firestore read fields are NEVER in the update mask.
   Missing documents are created with the legacy student's read state. */
function nePublish(PDO $conn, int $id): int {
    $started=microtime(true); $confirmed=0;
    $q=$conn->prepare("SELECT student_id FROM notification_firestore_outbox WHERE notification_id=? AND operation='upsert' AND applied_revision<revision ORDER BY student_id LIMIT 150");
    $q->execute([$id]); $ids=$q->fetchAll(PDO::FETCH_COLUMN); $q->closeCursor();
    foreach (array_chunk($ids, 25) as $batch) {
        if (microtime(true)-$started>12) break;
        $pending=[];
        try {
            $conn->beginTransaction();
            $row=neFetch($conn,$id,true);
            if (!$row || (int)$row['expires_unix']<=time()) { $conn->rollBack(); break; }
            $fields=neFields($row);
            $lock=$conn->prepare("SELECT revision, applied_revision, operation FROM notification_firestore_outbox WHERE notification_id=? AND student_id=? FOR UPDATE");
            $names=[];
            foreach ($batch as $sid) {
                $sid=(int)$sid; $lock->execute([$id,$sid]); $state=$lock->fetch(PDO::FETCH_ASSOC); $lock->closeCursor();
                if (!$state || $state['operation']!=='upsert' || (int)$state['revision']<=(int)$state['applied_revision']) continue;
                $name=pjmcFsNotificationName($sid,$id); $names[]=$name; $pending[$name]=[$sid,(int)$state['revision']];
            }
            if (!$names) { $conn->commit(); continue; }
            $docs=pjmcFsRequest('POST', ':batchGet', ['documents'=>$names]);
            // Firestore returns an array of found/missing results (order not guaranteed).
            $byName=[];
            foreach ($docs as $entry) {
                if (isset($entry['found']['name'],$entry['found']['updateTime'])) $byName[$entry['found']['name']]=['found'=>$entry['found']];
                elseif (isset($entry['missing'])) $byName[$entry['missing']]=['missing'=>true];
            }
            $writes=[];
            $read=$conn->prepare('SELECT UNIX_TIMESTAMP(read_at) FROM notification_reads WHERE notification_id=? AND student_id=? LIMIT 1');
            foreach ($pending as $name=>[$sid,$revision]) {
                if (!isset($byName[$name])) throw new RuntimeException('Incomplete Firestore lookup.');
                $f=$fields;
                if (isset($byName[$name]['found'])) {
                    $writes[]=['update'=>['name'=>$name,'fields'=>$f], 'updateMask'=>['fieldPaths'=>array_keys($f)], 'currentDocument'=>['updateTime'=>$byName[$name]['found']['updateTime']]];
                } else {
                    $read->execute([$id,$sid]); $readTime=$read->fetchColumn(); $read->closeCursor();
                    $isRead=$readTime!==false && (int)$readTime>0;
                    $f['isRead']=['booleanValue'=>$isRead];
                    $f['readAt']=$isRead ? ['timestampValue'=>gmdate('Y-m-d\TH:i:s\Z',(int)$readTime)] : ['nullValue'=>null];
                    $writes[]=['update'=>['name'=>$name,'fields'=>$f], 'currentDocument'=>['exists'=>false]];
                }
            }
            $ack = pjmcFsCommit($writes);
            if (!isset($ack['writeResults']) || !is_array($ack['writeResults']) || count($ack['writeResults']) !== count($writes)) {
                throw new RuntimeException('Incomplete Firestore edit acknowledgement.');
            }
            $done=$conn->prepare("UPDATE notification_firestore_outbox SET applied_revision=?, attempts=attempts+1, last_error=NULL, synced_at=NOW() WHERE notification_id=? AND student_id=? AND revision=? AND operation='upsert'");
            foreach ($pending as [$sid,$revision]) $done->execute([$revision,$id,$sid,$revision]);
            $conn->commit(); $confirmed+=count($writes);
        } catch (Throwable $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            error_log('PJMC edit Firestore sync: '.$e->getMessage());
            try {
                $fail=$conn->prepare("UPDATE notification_firestore_outbox SET attempts=attempts+1,last_error=? WHERE notification_id=? AND student_id=? AND revision=? AND operation='upsert' AND applied_revision<revision");
                foreach ($pending as [$sid,$revision]) $fail->execute(['Edit sync unconfirmed; retry required.',$id,$sid,$revision]);
            } catch (Throwable $ignored) { error_log('PJMC edit outbox status failed.'); }
            break;
        }
    }
    return $confirmed;
}



/* =========================================================
   HELPER FUNCTIONS
========================================================= */

function e($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function editRedirect($id, $message)
{
    $_SESSION['error'] = $message;

    header("Location: edit.php?id=" . $id);
    exit;
}

function validHttpsUrl($url)
{
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return false;
    }

    $parts = parse_url($url);

    return
        strtolower($parts['scheme'] ?? '') === 'https'
        && !empty($parts['host'])
        && !isset($parts['user'])
        && !isset($parts['pass']);
}

function textLength($text)
{
    return function_exists('mb_strlen')
        ? mb_strlen($text, 'UTF-8')
        : strlen($text);
}

/* =========================================================
   VALIDATE ACTION BUTTON
========================================================= */

function buildEditAction($text, $url, $label)
{
    $text = trim((string)$text);
    $url = trim((string)$url);

    if ($text === '' && $url === '') {
        return null;
    }

    if ($text === '' || $url === '') {
        throw new InvalidArgumentException(
            $label . ': Button Text और URL दोनों जरूरी हैं।'
        );
    }

    if (textLength($text) > 40) {
        throw new InvalidArgumentException(
            $label . ': Button Text बहुत लंबा है।'
        );
    }

    if (
        strlen($url) > 1000 ||
        !validHttpsUrl($url)
    ) {
        throw new InvalidArgumentException(
            $label . ': Valid HTTPS URL डालें।'
        );
    }

    return [
        'text' => $text,
        'url' => $url
    ];
}

/* =========================================================
   GET NOTIFICATION ID
========================================================= */

$id = (int)($_GET['id'] ?? 0);

if ($id <= 0) {

    $_SESSION['error'] =
        'Invalid notification ID.';

    header("Location: index.php");
    exit;
}

/* =========================================================
   CSRF SECURITY
========================================================= */

if (empty($_SESSION['notification_edit_csrf'])) {

    $_SESSION['notification_edit_csrf'] =
        bin2hex(random_bytes(32));
}

$csrfToken =
    $_SESSION['notification_edit_csrf'];

/* =========================================================
   FETCH EXISTING NOTIFICATION
========================================================= */

$conn->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

$stmt = $conn->prepare("

    SELECT *, UNIX_TIMESTAMP(created_at) AS created_unix,
        UNIX_TIMESTAMP(LEAST(COALESCE(expires_at, DATE_ADD(created_at, INTERVAL 5 DAY)),
        DATE_ADD(created_at, INTERVAL 5 DAY))) AS expires_unix

    FROM notifications

    WHERE id = ?

    AND deleted_at IS NULL

    LIMIT 1

");

$stmt->execute([$id]);

$data = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$data) {

    $_SESSION['error'] =
        'Notification not found or already deleted.';

    header("Location: index.php");
    exit;
}

/* =========================================================
   AVAILABLE NOTIFICATION ICONS
========================================================= */

$icons = [

    'fa-bell' => 'General',

    'fa-book' => 'Study',

    'fa-bullhorn' => 'Notice',

    'fa-indian-rupee-sign' => 'Fees',

    'fa-trophy' => 'Achievement',

    'fa-birthday-cake' => 'Birthday',

    'fa-graduation-cap' => 'Education',

    'fa-calendar-days' => 'Event',

    'fa-circle-exclamation' => 'Important',

    'fa-rocket' => 'Space Explorer',

    'fa-gamepad' => 'Games',

    'fa-gift' => 'Special Offer',

    'fa-star' => 'Premium',

    'fa-circle-info' => 'Information',

    'fa-clock' => 'Reminder'
];

$currentIcon = $data['icon'] ?: 'fa-bell';

if (
    preg_match('/^fa-[a-z0-9-]+$/', $currentIcon)
    && !isset($icons[$currentIcon])
) {
    $icons[$currentIcon] = 'Current Icon';
}

/* =========================================================
   HANDLE UPDATE REQUEST
========================================================= */

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {

    $receivedToken =
        (string)($_POST['csrf_token'] ?? '');

    if (!hash_equals($csrfToken, $receivedToken)) {

        editRedirect(
            $id,
            'Invalid security token.'
        );
    }

    $uploadedFile = null;
    $databaseSaved = false;

    try {

        /* =============================================
           FORM DATA
        ============================================= */

        $title = trim(
            (string)($_POST['title'] ?? '')
        );

        $message = trim(
            (string)($_POST['message'] ?? '')
        );

        $icon = trim(
            (string)($_POST['icon'] ?? 'fa-bell')
        );

        if ($title === '') {
            throw new InvalidArgumentException(
                'Notification title जरूरी है।'
            );
        }

        if ($message === '') {
            throw new InvalidArgumentException(
                'Notification message जरूरी है।'
            );
        }

        if (textLength($title) > 150) {
            throw new InvalidArgumentException(
                'Title अधिकतम 150 characters होना चाहिए।'
            );
        }

        if (textLength($message) > 1000) {
            throw new InvalidArgumentException(
                'Message अधिकतम 1000 characters होना चाहिए।'
            );
        }

        if (!isset($icons[$icon])) {
            $icon = 'fa-bell';
        }

        /* =============================================
           THREE ACTION BUTTONS
        ============================================= */

        $actions = [];

        for ($i = 1; $i <= 3; $i++) {

            $action = buildEditAction(

                $_POST["link{$i}_text"] ?? '',

                $_POST["link{$i}_url"] ?? '',

                'Action ' . $i
            );

            if ($action !== null) {
                $actions[] = $action;
            }
        }

        /* =============================================
           MAIN BUTTON
        ============================================= */

        $mainButton = buildEditAction(

            $_POST['main_button_text'] ?? '',

            $_POST['main_button_url'] ?? '',

            'Main Button'
        );

        $link = '';

        if (!empty($actions) || $mainButton !== null) {

            $link = json_encode([

                'version' => 1,

                'actions' => $actions,

                'main_button' => $mainButton

            ], JSON_UNESCAPED_UNICODE |
               JSON_UNESCAPED_SLASHES |
               JSON_INVALID_UTF8_SUBSTITUTE);

            if ($link === false) {

                throw new RuntimeException(
                    'Notification links encoding failed.'
                );
            }
        }

        // Lock the source notification before editing and queueing its recipients.
        $conn->beginTransaction();
        $locked = neFetch($conn, $id, true);
        if (!$locked || (int)$locked['expires_unix'] <= time()) {
            throw new InvalidArgumentException('Notification expired or deleted.');
        }
        $data = $locked;

        // Resolve timer against the locked, authoritative notification lifetime.
        $timer = neEditTimerFromPost($_POST, $locked);
        if ($timer !== null) {
            if (PJMC_COUNTDOWN_SINGLE_STUDENT_TEST) {
                $pilotStudent = (int)($locked['student_id'] ?? 0);
                if ($pilotStudent <= 0 || !empty($locked['class'])) {
                    throw new InvalidArgumentException('Countdown test: only a personal notification can use a timer.');
                }
                // Verify the actual send-time audience under the same transaction.
                $pilotQuery = $conn->prepare('SELECT student_id, operation FROM notification_firestore_outbox WHERE notification_id=? ORDER BY student_id FOR UPDATE');
                $pilotQuery->execute([(int)$locked['id']]);
                $pilotRecipients = $pilotQuery->fetchAll(PDO::FETCH_ASSOC);
                $pilotQuery->closeCursor();
                if (count($pilotRecipients) !== 1 ||
                    (int)$pilotRecipients[0]['student_id'] !== $pilotStudent ||
                    $pilotRecipients[0]['operation'] !== 'upsert') {
                    throw new InvalidArgumentException('Countdown test: original single-student audience could not be verified.');
                }
            }
            $link = json_encode(pjmcTimerAttach([
                'version'=>1, 'actions'=>$actions, 'main_button'=>$mainButton
            ], $timer), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            neTimerCheckCapacity($conn, $link);
        }

        /* =============================================
           KEEP EXISTING IMAGE
        ============================================= */

        $imageUrl = trim(
            (string)($data['image_url'] ?? '')
        );

        /* =============================================
           REMOVE CURRENT IMAGE
        ============================================= */

        if (
            ($_POST['remove_image'] ?? '') === '1'
        ) {
            $imageUrl = '';
        }

        /* =============================================
           UPLOAD NEW IMAGE
        ============================================= */

        if (

            isset($_FILES['notification_photo']['error'])

            && $_FILES['notification_photo']['error']
                !== UPLOAD_ERR_NO_FILE

        ) {

            $file = $_FILES['notification_photo'];

            if ($file['error'] !== UPLOAD_ERR_OK) {

                throw new InvalidArgumentException(
                    'Notification photo upload failed.'
                );
            }

            if (
                $file['size'] <= 0 ||
                $file['size'] > 5 * 1024 * 1024
            ) {

                throw new InvalidArgumentException(
                    'Photo अधिकतम 5 MB की हो सकती है।'
                );
            }

            $imageInfo = @getimagesize(
                $file['tmp_name']
            );

            if ($imageInfo === false) {

                throw new InvalidArgumentException(
                    'Invalid image file.'
                );
            }

            $allowedMimes = [

                'image/jpeg' => 'jpg',

                'image/png' => 'png',

                'image/webp' => 'webp'
            ];

            $mimeType =
                $imageInfo['mime'] ?? '';

            if (!isset($allowedMimes[$mimeType])) {

                throw new InvalidArgumentException(
                    'Only JPG, PNG and WebP allowed.'
                );
            }

            if (
                $imageInfo[0] > 6000 ||
                $imageInfo[1] > 6000
            ) {

                throw new InvalidArgumentException(
                    'Image dimensions बहुत बड़ी हैं।'
                );
            }

            /* =========================================
               IMAGE STORAGE DIRECTORY
            ========================================= */

            $uploadDir =

                dirname(__DIR__, 2)

                . '/uploads/notifications/';

            if (

                !is_dir($uploadDir)

                && !mkdir($uploadDir, 0755, true)

            ) {

                throw new RuntimeException(
                    'Image folder creation failed.'
                );
            }

            if (!is_writable($uploadDir)) {

                throw new RuntimeException(
                    'Image folder is not writable.'
                );
            }

            $fileName =

                'notification_'

                . date('Ymd_His')

                . '_'

                . bin2hex(random_bytes(8))

                . '.'

                . $allowedMimes[$mimeType];

            $targetFile =
                $uploadDir . $fileName;

            if (!move_uploaded_file(

                $file['tmp_name'],

                $targetFile

            )) {

                throw new RuntimeException(
                    'Image save failed.'
                );
            }

            $uploadedFile = $targetFile;

            /* =========================================
               WEBSITE IMAGE URL
            ========================================= */

            $host = strtolower(
                (string)parse_url(
                    'https://' . ($_SERVER['HTTP_HOST'] ?? ''),
                    PHP_URL_HOST
                )
            );

            if (!preg_match(
                '/^[a-z0-9.-]+$/',
                $host
            )) {

                throw new RuntimeException(
                    'Invalid website host.'
                );
            }

            $imageUrl =

                'https://'

                . $host

                . '/uploads/notifications/'

                . rawurlencode($fileName);
        }

        /* =============================================
           UPDATE DATABASE

           IMPORTANT:
           Original notification ID remains unchanged.

           student_id, class and created_at
           are not modified.
        ============================================= */

        if ($timer !== null) neTimerCheckPushSize($locked, $title, $message, $link, $imageUrl);

        $update = $conn->prepare("

            UPDATE notifications

            SET

                title = ?,

                message = ?,

                icon = ?,

                link = ?,

                image_url = ?,

                updated_at = CURRENT_TIMESTAMP

            WHERE id = ?

            AND deleted_at IS NULL

        ");

        $update->execute([

            $title,

            $message,

            $icon,

            $link,

            $imageUrl,

            $id
        ]);

        if ($update->rowCount() === 0) {

            $check = $conn->prepare("

                SELECT id

                FROM notifications

                WHERE id = ?

                AND deleted_at IS NULL

            ");

            $check->execute([$id]);

            if (!$check->fetchColumn()) {

                throw new RuntimeException(
                    'Notification no longer exists.'
                );
            }
        }

        // Queue content changes atomically with the MySQL update.
        $queued = neQueue($conn, $locked);
        $conn->commit();
        $databaseSaved = true;

        // Best-effort publication. Existing readAt/isRead stay unchanged.
        // The durable outbox retains unconfirmed revisions for a future retry worker.
        $confirmed = 0;
        $pending = null;
        try {
            $confirmed = nePublish($conn, $id);
            $pendingStmt = $conn->prepare("SELECT COUNT(*) FROM notification_firestore_outbox
                WHERE notification_id = ? AND applied_revision < revision");
            $pendingStmt->execute([$id]);
            $pending = (int)$pendingStmt->fetchColumn();
            $pendingStmt->closeCursor();
        } catch (Throwable $syncError) {
            if ($conn->inTransaction()) $conn->rollBack();
            error_log('PJMC edit publish error: ' . $syncError->getMessage());
        }
        $_SESSION['success'] = 'Notification updated in MySQL.'
            . ' | Firestore confirmed: ' . $confirmed
            . ' | Firestore pending: ' . ($pending === null ? 'Unknown; check outbox' : $pending) . pjmcPushSummary($conn,$id);

        header("Location: index.php");
        exit;

    } catch (Throwable $e) {

        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        /* Remove failed newly uploaded image only */

        if (
            !$databaseSaved
            && $uploadedFile !== null
            && is_file($uploadedFile)
        ) {
            @unlink($uploadedFile);
        }

        error_log(

            'PJMC Notification Edit Error: '

            . $e->getMessage()
        );

        editRedirect(

            $id,

            $e instanceof InvalidArgumentException

                ? $e->getMessage()

                : 'Notification update failed.'
        );
    }
}

/* =========================================================
   PARSE EXISTING ACTION BUTTONS
========================================================= */

$existingActions = [];

$existingMainButton = null;
$timerLoadError = false;
$existingTimer = null;
try {
    $existingTimer = neTimerFromLink((string)($data['link'] ?? ''));
} catch (Throwable $timerError) {
    $timerLoadError = true;
    error_log('PJMC timer configuration could not be loaded.');
}
$timerCompletion = $existingTimer['completion'] ?? [];
$timerDateTime = $existingTimer !== null
    ? (new DateTimeImmutable('@' . $existingTimer['end_at']))->setTimezone(new DateTimeZone('Asia/Kolkata'))
    : null;

$rawLink = trim(
    (string)($data['link'] ?? '')
);

if ($rawLink !== '') {

    $decodedLink = json_decode(
        $rawLink,
        true
    );

    if (is_array($decodedLink)) {

        foreach (

            array_slice(
                (array)($decodedLink['actions'] ?? []),
                0,
                3
            )

            as $item

        ) {

            if (is_array($item)) {

                $existingActions[] = [

                    'text' =>
                        (string)($item['text'] ?? ''),

                    'url' =>
                        (string)($item['url'] ?? '')
                ];
            }
        }

        if (is_array(
            $decodedLink['main_button'] ?? null
        )) {

            $existingMainButton =
                $decodedLink['main_button'];
        }

    } elseif (validHttpsUrl($rawLink)) {

        $existingMainButton = [

            'text' => 'View Details',

            'url' => $rawLink
        ];
    }
}

/* =========================================================
   EXISTING IMAGE
========================================================= */

$currentImage = trim(
    (string)($data['image_url'] ?? '')
);

if (!validHttpsUrl($currentImage)) {
    $currentImage = '';
}

/* =========================================================
   NOTIFICATION TARGET
========================================================= */

if (!empty($data['student_id'])) {

    $target =
        'Selected Student • ID: '
        . (int)$data['student_id'];

} elseif (!empty($data['class'])) {

    $target =
        'Class: ' . $data['class'];

} else {

    $target = 'All Students';
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>Edit Notification | PJMC Admin</title>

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
    href="../assets/css/admin.css"
>

<style>

:root {
    --primary: #5367e9;
    --secondary: #8b5cf6;
    --dark: #263248;
    --muted: #758198;
}

body {

    min-height: 100vh;

    background:
        radial-gradient(
            circle at 10% 10%,
            #dce8ff,
            transparent 45%
        ),
        radial-gradient(
            circle at 90% 40%,
            #e9dcff,
            transparent 45%
        ),
        #eef3fa;

    font-family:
        'Segoe UI', Arial, sans-serif;
}

.notification-editor {

    max-width: 950px;

    margin: 25px auto;
}

.glass-card {

    background: rgba(255,255,255,.68);

    backdrop-filter: blur(22px);

    -webkit-backdrop-filter: blur(22px);

    border: 1px solid rgba(255,255,255,.9);

    border-radius: 26px;

    box-shadow:
        0 15px 40px rgba(52,68,110,.10);

    overflow: hidden;
}

.editor-header {

    padding: 26px;

    background:
        linear-gradient(
            135deg,
            #5367e9,
            #8b5cf6
        );

    color: #fff;

    display: flex;

    align-items: center;

    gap: 16px;
}

.header-icon {

    width: 58px;

    height: 58px;

    border-radius: 18px;

    display: grid;

    place-items: center;

    background: rgba(255,255,255,.20);

    font-size: 24px;
}

.editor-header h3 {

    margin: 0;

    font-size: 24px;

    font-weight: 800;
}

.editor-header p {

    margin: 5px 0 0;

    font-size: 13px;

    opacity: .9;
}

.editor-body {
    padding: 26px;
}

.target-box {

    padding: 17px;

    border-radius: 18px;

    background: rgba(83,103,233,.07);

    border: 1px solid rgba(83,103,233,.12);

    margin-bottom: 22px;

    color: var(--dark);
}

.target-label {

    font-size: 11px;

    font-weight: 800;

    letter-spacing: 1px;

    color: var(--muted);
}

.section-box {

    background: rgba(255,255,255,.63);

    border: 1px solid rgba(255,255,255,.95);

    border-radius: 20px;

    padding: 20px;

    margin-bottom: 20px;
}

.section-title {

    font-size: 16px;

    font-weight: 800;

    color: var(--dark);

    margin-bottom: 18px;
}

.section-title i {

    color: var(--primary);

    margin-right: 8px;
}

.form-label {

    font-size: 13px;

    font-weight: 700;

    color: var(--dark);
}

.form-control,
.form-select {

    background: rgba(255,255,255,.8);

    border: 1px solid #dce4f0;

    border-radius: 13px;

    min-height: 48px;

    padding: 10px 13px;
}

.form-control:focus,
.form-select:focus {

    border-color: var(--primary);

    box-shadow:
        0 0 0 4px rgba(83,103,233,.10);
}

textarea.form-control {

    min-height: 140px;

    resize: vertical;
}

.image-preview {

    width: 100%;

    max-height: 300px;

    object-fit: contain;

    background: #e8eef9;

    border-radius: 17px;

    margin-bottom: 14px;
}

.action-box {

    padding: 15px;

    border: 1px solid #e0e6f2;

    border-radius: 15px;

    margin-bottom: 13px;

    background: rgba(255,255,255,.45);
}

.action-heading {

    font-size: 13px;

    font-weight: 800;

    color: var(--primary);

    margin-bottom: 12px;
}

.sync-info {

    display: flex;

    align-items: flex-start;

    gap: 12px;

    color: #40537b;

    background: rgba(83,103,233,.08);

    border-radius: 16px;

    padding: 15px;

    font-size: 13px;
}

.button-row {

    display: flex;

    justify-content: space-between;

    gap: 12px;

    margin-top: 24px;
}

.back-btn,
.save-btn {

    min-height: 50px;

    padding: 14px 24px;

    border-radius: 15px;

    font-weight: 700;

    text-align: center;

    text-decoration: none;
}

.back-btn {

    color: #536079;

    background: #e6ecf6;
}

.save-btn {

    color: #fff;

    border: none;

    background:
        linear-gradient(
            135deg,
            #5367e9,
            #8b5cf6
        );

    box-shadow:
        0 8px 22px rgba(83,103,233,.25);
}

.save-btn:hover {

    opacity: .92;
}

@media(max-width:600px) {

    .editor-body {
        padding: 15px;
    }

    .editor-header {
        padding: 20px;
    }

    .editor-header h3 {
        font-size: 19px;
    }

    .section-box {
        padding: 15px;
    }

    .button-row {
        flex-direction: column-reverse;
    }

    .back-btn,
    .save-btn {
        width: 100%;
    }
}


/* Smart Countdown editor */
.pjmc-timer-fields { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:12px; margin-top:12px; }
.pjmc-timer-fields .input-group .form-control-color { flex:0 0 48px; min-width:48px; padding:4px; }
.pjmc-timer-preview { max-width:360px; margin-inline:auto; background:#fff; color:#24334d; padding:14px; border:1px solid #dce4f0; border-radius:16px; overflow-wrap:anywhere; }
.pjmc-timer-preview img { width:100%; max-height:140px; object-fit:contain; border-radius:9px; margin-top:8px; }
.pjmc-timer-preview-actions { display:flex; gap:5px; flex-wrap:wrap; margin-top:8px; }
.pjmc-timer-preview-actions span { flex:1 1 auto; padding:6px; border-radius:7px; background:#edf1ff; color:#5268ce; font-size:11px; text-align:center; }
.pjmc-timer-button { padding:8px; font-size:13px; box-sizing:border-box; }
#timerFields[hidden], .pjmc-timer-preview [hidden] { display:none !important; }
@media(max-width:600px) { .pjmc-timer-fields { grid-template-columns:1fr; } }

</style>

</head>

<body>

<?php include("../includes/sidebar.php"); ?>

<div class="main-content">

<?php include("../includes/topbar.php"); ?>

<div class="container-fluid">

<div class="notification-editor">

<div class="glass-card">

<!-- HEADER -->

<div class="editor-header">

    <div class="header-icon">
        <i class="fa-solid fa-pen-to-square"></i>
    </div>

    <div>

        <h3>Edit Notification</h3>

        <p>
            PJMC Notification Management System
        </p>

    </div>

</div>

<div class="editor-body">

<!-- ERROR MESSAGE -->

<?php if (!empty($_SESSION['error'])): ?>

    <div class="alert alert-danger">

        <?= e($_SESSION['error']) ?>

    </div>

    <?php unset($_SESSION['error']); ?>

<?php endif; ?>

<!-- NOTIFICATION TARGET -->

<div class="target-box">

    <div class="target-label">
        NOTIFICATION TARGET
    </div>

    <div class="fw-bold mt-1">

        <i class="fa-solid fa-users"></i>

        <?= e($target) ?>

    </div>

    <small class="text-muted">

        Notification ID: #<?= $id ?>

    </small>

</div>

<!-- EDIT FORM -->

<form
    method="POST"
    enctype="multipart/form-data"
    action="edit.php?id=<?= $id ?>"
>

<input
    type="hidden"
    name="csrf_token"
    value="<?= e($csrfToken) ?>"
>

<!-- BASIC DETAILS -->

<div class="section-box">

    <div class="section-title">

        <i class="fa-solid fa-bell"></i>

        Notification Details

    </div>

    <div class="mb-3">

        <label class="form-label">

            Notification Title

        </label>

        <input
            type="text"
            name="title"
            class="form-control"
            maxlength="150"
            value="<?= e($data['title']) ?>"
            required
        >

    </div>

    <div class="mb-3">

        <label class="form-label">

            Notification Message

        </label>

        <textarea
            name="message"
            class="form-control"
            maxlength="1000"
            required
        ><?= e($data['message']) ?></textarea>

    </div>

    <div>

        <label class="form-label">

            Notification Icon

        </label>

        <select
            name="icon"
            class="form-select"
        >

            <?php foreach ($icons as $value => $label): ?>

                <option

                    value="<?= e($value) ?>"

                    <?= $currentIcon === $value
                        ? 'selected' : '' ?>

                >

                    <?= e($label) ?>

                </option>

            <?php endforeach; ?>

        </select>

    </div>

</div>

<!-- PHOTO EDITOR -->

<div class="section-box">

    <div class="section-title">

        <i class="fa-solid fa-image"></i>

        Notification Photo

    </div>

    <img

        id="photoPreview"

        class="image-preview"

        <?php if ($currentImage !== ''): ?>

            src="<?= e($currentImage) ?>"

        <?php else: ?>

            style="display:none;"

        <?php endif; ?>

        alt="Notification Photo"

    >

    <label class="form-label">

        Upload New Photo

    </label>

    <input

        type="file"

        name="notification_photo"

        id="notificationPhoto"

        class="form-control"

        accept="image/jpeg,image/png,image/webp"

    >

    <small class="text-muted">

        JPG, PNG, WebP • Maximum 5 MB

    </small>

    <?php if ($currentImage !== ''): ?>

        <div class="form-check mt-3">

            <input

                type="checkbox"

                class="form-check-input"

                name="remove_image"

                id="removeImage"

                value="1"

            >

            <label

                class="form-check-label text-danger"

                for="removeImage"

            >

                Remove current photo

            </label>

        </div>

    <?php endif; ?>

</div>

<!-- ACTION LINKS -->

<div class="section-box">

    <div class="section-title">

        <i class="fa-solid fa-link"></i>

        Notification Action Buttons

    </div>

    <?php for ($i = 1; $i <= 3; $i++): ?>

        <?php

        $action =
            $existingActions[$i - 1] ?? [];

        ?>

        <div class="action-box">

            <div class="action-heading">

                Action Button <?= $i ?>

            </div>

            <div class="row g-2">

                <div class="col-md-5">

                    <label class="form-label">

                        Button Text

                    </label>

                    <input

                        type="text"

                        name="link<?= $i ?>_text"

                        class="form-control"

                        maxlength="40"

                        value="<?= e($action['text'] ?? '') ?>"

                        placeholder="View Details"

                    >

                </div>

                <div class="col-md-7">

                    <label class="form-label">

                        Button URL

                    </label>

                    <input

                        type="url"

                        name="link<?= $i ?>_url"

                        class="form-control"

                        maxlength="1000"

                        value="<?= e($action['url'] ?? '') ?>"

                        placeholder="https://example.com"

                    >

                </div>

            </div>

        </div>

    <?php endfor; ?>

</div>

<!-- MAIN BUTTON -->

<div class="section-box">

    <div class="section-title">

        <i class="fa-solid fa-hand-pointer"></i>

        Main Action Button

    </div>

    <div class="row g-3">

        <div class="col-md-5">

            <label class="form-label">

                Button Text

            </label>

            <input

                type="text"

                name="main_button_text"

                class="form-control"

                maxlength="40"

                value="<?= e(
                    $existingMainButton['text'] ?? ''
                ) ?>"

                placeholder="Open Now"

            >

        </div>

        <div class="col-md-7">

            <label class="form-label">

                Button URL

            </label>

            <input

                type="url"

                name="main_button_url"

                class="form-control"

                maxlength="1000"

                value="<?= e(
                    $existingMainButton['url'] ?? ''
                ) ?>"

                placeholder="https://example.com"

            >

        </div>

    </div>

</div>

    <!-- PJMC SMART COUNTDOWN: Part 1E -->
    <div class="section-box">
        <div class="form-check form-switch mb-2">
            <input class="form-check-input" type="checkbox" role="switch"
                   name="timer_enabled" id="timerEnabled" value="1"
                   <?= $existingTimer !== null ? 'checked' : '' ?> <?= $timerLoadError ? 'disabled' : '' ?>>
            <label class="form-check-label fw-bold" for="timerEnabled">
                <i class="fa-solid fa-clock"></i> Countdown Timer
            </label>
        </div>
        <input type="hidden" name="timer_form_ready" id="timerFormReady" value="0">
        <input type="hidden" name="timer_original_hash" value="<?= e(neTimerFingerprint($existingTimer)) ?>">
        <?php if ($timerLoadError): ?>
            <div class="alert alert-warning">Saved countdown could not be loaded. Changes are blocked.</div>
        <?php endif; ?>
        <div id="timerFields" hidden>
            <div class="pjmc-timer-fields">
                <div>
                    <label class="form-label" for="timerDate">End date (IST)</label>
                    <input class="form-control" type="date" name="timer_date" id="timerDate" value="<?= e($timerDateTime ? $timerDateTime->format('Y-m-d') : '') ?>" disabled>
                </div>
                <div>
                    <label class="form-label" for="timerTime">End time (IST)</label>
                    <input class="form-control" type="time" name="timer_time" id="timerTime" value="<?= e($timerDateTime ? $timerDateTime->format('H:i') : '') ?>" disabled>
                </div>
            </div>
            <div class="pjmc-timer-fields mt-3">
                <div>
                    <label class="form-label" for="timerTextColor">Timer text color</label>
                    <div class="input-group">
                        <input class="form-control form-control-color" type="color" value="<?= e($existingTimer['text_color'] ?? '#FFFFFF') ?>"
                               data-timer-color="timerTextColor" aria-label="Pick timer text color" disabled>
                        <input class="form-control" type="text" name="timer_text_color" id="timerTextColor"
                               value="<?= e($existingTimer['text_color'] ?? '#FFFFFF') ?>" maxlength="7" pattern="#[0-9A-Fa-f]{6}" disabled>
                    </div>
                </div>
                <div>
                    <label class="form-label" for="timerBackground">Timer background</label>
                    <div class="input-group">
                        <input class="form-control form-control-color" type="color" value="<?= e($existingTimer['background_color'] ?? '#DC2626') ?>"
                               data-timer-color="timerBackground" aria-label="Pick timer background" disabled>
                        <input class="form-control" type="text" name="timer_background" id="timerBackground"
                               value="<?= e($existingTimer['background_color'] ?? '#DC2626') ?>" maxlength="7" pattern="#[0-9A-Fa-f]{6}" disabled>
                    </div>
                </div>
            </div>
            <hr>
            <div class="fw-bold small mb-3">After countdown</div>
            <div class="mb-3">
                <label class="form-label" for="timerFinalTitle">New title (optional)</label>
                <input class="form-control" name="timer_final_title" id="timerFinalTitle"
                       maxlength="150" value="<?= e($timerCompletion['title'] ?? '') ?>" placeholder="Keep original title" disabled>
            </div>
            <div class="mb-3">
                <label class="form-label" for="timerFinalMessage">New message (optional)</label>
                <textarea class="form-control" name="timer_final_message" id="timerFinalMessage"
                          rows="2" maxlength="1000" placeholder="Keep original message" disabled><?= e($timerCompletion['message'] ?? '') ?></textarea>
            </div>
            <div class="pjmc-timer-fields">
                <div>
                    <label class="form-label" for="timerFinalText">Button text</label>
                    <input class="form-control" name="timer_final_text" id="timerFinalText"
                           maxlength="60" value="<?= e($timerCompletion['text'] ?? '') ?>" placeholder="View Result" disabled>
                </div>
                <div>
                    <label class="form-label" for="timerFinalUrl">PJMC page URL</label>
                    <input class="form-control" type="url" name="timer_final_url" id="timerFinalUrl"
                           maxlength="1000" value="<?= e($timerCompletion['url'] ?? '') ?>" placeholder="https://shivamonline.gt.tc/student/..." disabled>
                </div>
            </div>
            <div class="pjmc-timer-fields mt-3">
                <div>
                    <label class="form-label" for="timerFinalTextColor">Button text color</label>
                    <div class="input-group">
                        <input class="form-control form-control-color" type="color" value="<?= e($timerCompletion['text_color'] ?? '#FFFFFF') ?>"
                               data-timer-color="timerFinalTextColor" aria-label="Pick button text color" disabled>
                        <input class="form-control" name="timer_final_text_color" id="timerFinalTextColor"
                               value="<?= e($timerCompletion['text_color'] ?? '#FFFFFF') ?>" maxlength="7" pattern="#[0-9A-Fa-f]{6}" disabled>
                    </div>
                </div>
                <div>
                    <label class="form-label" for="timerFinalBackground">Button background</label>
                    <div class="input-group">
                        <input class="form-control form-control-color" type="color" value="<?= e($timerCompletion['background_color'] ?? '#15803D') ?>"
                               data-timer-color="timerFinalBackground" aria-label="Pick button background" disabled>
                        <input class="form-control" name="timer_final_background" id="timerFinalBackground"
                               value="<?= e($timerCompletion['background_color'] ?? '#15803D') ?>" maxlength="7" pattern="#[0-9A-Fa-f]{6}" disabled>
                    </div>
                </div>
            </div>
            <div class="form-check mt-3">
                <input class="form-check-input" type="checkbox" name="timer_final_sound"
                       id="timerFinalSound" value="1" <?= !empty($timerCompletion['sound']) ? 'checked' : '' ?> disabled>
                <label class="form-check-label" for="timerFinalSound">Alert again when completed</label>
            </div>
            <div class="mt-3">
                <label class="form-label" for="timerPreviewMode">Preview</label>
                <select class="form-select" id="timerPreviewMode" disabled>
                    <option value="running">Live countdown</option>
                    <option value="completed">Completed button</option>
                </select>
            </div>
            <div class="pjmc-timer-preview mt-3" aria-label="Countdown preview">
                <small class="text-muted">PJMC Student</small>
                <div id="timerPreviewTitle" class="fw-bold mt-1"></div>
                <div id="timerPreviewMessage" class="small mt-1"></div>
                <img id="timerPreviewPhoto" alt="Notification photo" hidden>
                <div id="timerPreviewActions" class="pjmc-timer-preview-actions" hidden></div>
                <div id="previewTimerButton" class="pjmc-timer-button mt-2" hidden></div>
            </div>
            <div class="small text-muted mt-2" id="timerStageNotice">
                <?= !PJMC_COUNTDOWN_EDIT_ENABLED ? 'Preview only until timer editing is enabled.' : (PJMC_COUNTDOWN_SINGLE_STUDENT_TEST ? 'Timer testing: personal notifications only.' : '') ?>
            </div>
        </div>
    </div>

<!-- SYNC INFORMATION -->

<div class="sync-info">

    <i class="fa-solid fa-cloud-arrow-up fa-lg"></i>

    <div>

        <strong>Notification Sync</strong>

        <div class="mt-1">

            Changes are saved in MySQL and queued for Firestore.

            Existing student read status is preserved.

            Unconfirmed Firestore updates remain pending.

        </div>

    </div>

</div>

<!-- BUTTONS -->

<div class="button-row">

    <a
        href="index.php"
        class="back-btn"
    >

        <i class="fa-solid fa-arrow-left"></i>

        Back

    </a>

    <button

        type="submit"

        class="save-btn"

    >

        <i class="fa-solid fa-floppy-disk"></i>

        Update Notification

    </button>

</div>

</form>

</div>

</div>

</div>

</div>

</div>

<script src="notification_timer_studio.js"></script>
<script>

const photoInput =
    document.getElementById('notificationPhoto');

const photoPreview =
    document.getElementById('photoPreview');

const removeImage =
    document.getElementById('removeImage');

const originalImage =
    <?= json_encode(
        $currentImage,
        JSON_HEX_TAG |
        JSON_HEX_APOS |
        JSON_HEX_AMP |
        JSON_HEX_QUOT
    ) ?>;

let temporaryImageUrl = null;

function refreshPreview() {

    if (temporaryImageUrl) {

        URL.revokeObjectURL(
            temporaryImageUrl
        );

        temporaryImageUrl = null;
    }

    const file = photoInput.files[0];

    if (file) {

        temporaryImageUrl =
            URL.createObjectURL(file);

        photoPreview.src =
            temporaryImageUrl;

        photoPreview.style.display = 'block';

        return;
    }

    if (
        originalImage &&
        !(removeImage && removeImage.checked)
    ) {

        photoPreview.src = originalImage;

        photoPreview.style.display = 'block';

    } else {

        photoPreview.removeAttribute('src');

        photoPreview.style.display = 'none';
    }
}

photoInput.addEventListener(
    'change',
    function () {

        const file = this.files[0];

        if (file) {

            const allowed = [

                'image/jpeg',

                'image/png',

                'image/webp'
            ];

            if (!allowed.includes(file.type)) {

                alert('Only JPG, PNG and WebP allowed.');

                this.value = '';

            } else if (
                file.size > 5 * 1024 * 1024
            ) {

                alert('Maximum photo size is 5 MB.');

                this.value = '';

            } else if (removeImage) {

                removeImage.checked = false;
            }
        }

        refreshPreview();
    }
);

if (removeImage) {

    removeImage.addEventListener(
        'change',
        function () {

            if (this.checked) {

                photoInput.value = '';
            }

            refreshPreview();
        }
    );
}


// Countdown preview: keeps the existing photo editor and normal form behavior.
(function () {
    'use strict';
    const $ = id => document.getElementById(id);
    const checkbox = $('timerEnabled');
    const form = checkbox.form;
    const panel = $('timerFields');
    const api = window.PjmcTimerStudio;
    const original = <?= (int)($existingTimer['end_at'] ?? 0) ?>;
    const canEdit = <?= PJMC_COUNTDOWN_EDIT_ENABLED ? 'true' : 'false' ?>;
    const loadError = <?= $timerLoadError ? 'true' : 'false' ?>;
    if (loadError) {
        form.addEventListener('submit', event => {
            event.preventDefault();
            alert('Saved countdown could not be loaded.');
        });
        return;
    }
    function sync() {
        panel.hidden = !checkbox.checked;
        panel.querySelectorAll('input,textarea,select').forEach(node => { node.disabled = !checkbox.checked; });
    }
    function previewCopy() {
        if (!checkbox.checked) return;
        const end = api.toEpoch($('timerDate').value, $('timerTime').value);
        const completed = $('timerPreviewMode').value === 'completed' ||
            (end !== null && end <= Math.floor(Date.now() / 1000));
        const title = form.elements.namedItem('title').value.trim() || 'Notification Title';
        const message = form.elements.namedItem('message').value.trim() || 'Notification Message';
        $('timerPreviewTitle').textContent = completed ? $('timerFinalTitle').value.trim() || title : title;
        $('timerPreviewMessage').textContent = completed ? $('timerFinalMessage').value.trim() || message : message;
        const image = $('timerPreviewPhoto');
        const src = photoPreview.getAttribute('src');
        image.hidden = !src || photoPreview.style.display === 'none';
        if (!image.hidden && image.getAttribute('src') !== src) image.src = src;
        else if (image.hidden) image.removeAttribute('src');
        const actions = $('timerPreviewActions');
        actions.replaceChildren();
        for (let i=1; i<=3; i++) {
            const text = form.elements.namedItem('link'+i+'_text').value.trim();
            const url = form.elements.namedItem('link'+i+'_url').value.trim();
            if (text && /^https:\/\//i.test(url)) {
                const item = document.createElement('span'); item.textContent = text; actions.appendChild(item);
            }
        }
        actions.hidden = !actions.childElementCount;
    }
    form.addEventListener('submit', event => {
        if ((!canEdit && (checkbox.checked || original > 0)) || (original > 0 && $('timerFormReady').value !== '1')) {
            event.preventDefault();
            alert('Countdown editing is not enabled yet.');
        }
    });
    if (!api) {
        checkbox.disabled = true;
        if (original === 0) checkbox.checked = false;
        return;
    }
    form.addEventListener('input', event => {
        const node = event.target;
        if (node.dataset.timerColor) $(node.dataset.timerColor).value = node.value.toUpperCase();
        else if (node.id && /^#[0-9a-f]{6}$/i.test(node.value || '')) {
            panel.querySelectorAll('[data-timer-color]').forEach(picker => {
                if (picker.dataset.timerColor === node.id) picker.value = node.value;
            });
        }
        if (node === checkbox) sync();
        previewCopy();
    });
    form.addEventListener('change', event => {
        if (event.target === checkbox) sync();
        previewCopy();
    });
    sync();
    const controller = api.mount(form, {
        panel, preview:$('previewTimerButton'), mode:$('timerPreviewMode'),
        originalEnd:original, createdAt:<?= (int)$data['created_unix'] ?>,
        expiresAt:<?= (int)$data['expires_unix'] ?>
    });
    if (!controller) { checkbox.disabled = true; return; }
    $('timerFormReady').value = '1';
    refreshPreview();
    previewCopy();
    const tick = setInterval(() => { if (!document.hidden) previewCopy(); }, 1000);
    window.addEventListener('pagehide', event => {
        if (!event.persisted) { clearInterval(tick); controller.destroy(); }
    });
})();

</script>

</body>

</html>
