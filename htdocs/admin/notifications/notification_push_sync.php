<?php
/* Internal helper: call only from the authenticated admin mutation/retry pages.
 * FCM acceptance is NOT proof of delivery. Independent durable revision ledger. */
if (!defined('PJMC_NOTIFICATION_PUSH_INTERNAL')) { http_response_code(403); exit; }

function pjmcPushJson(array $data): string {
    return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
}
function pjmcPushB64(string $v): string { return rtrim(strtr(base64_encode($v), '+/', '-_'), '='); }
function pjmcPushHttp(string $url, string $body, array $headers, int $ms): array {
    $ch = curl_init($url);
    try {
        curl_setopt_array($ch, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>$body, CURLOPT_HTTPHEADER=>$headers,
            CURLOPT_RETURNTRANSFER=>true, CURLOPT_FOLLOWLOCATION=>false, CURLOPT_CONNECTTIMEOUT_MS=>min(2000,$ms),
            CURLOPT_TIMEOUT_MS=>$ms, CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2]);
        $raw = curl_exec($ch); $code = (int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
        if ($raw === false) throw new RuntimeException('FCM request failed.');
        return [$code, json_decode($raw,true)];
    } finally { curl_close($ch); }
}
function pjmcPushToken(): string {
    static $token = null;
    if ($token !== null) return $token;
    if (!defined('PJMC_INTERNAL_ACCESS')) define('PJMC_INTERNAL_ACCESS', true);
    $keyfile=__DIR__.'/../../private/firebase_private.php';
    if (!is_readable($keyfile)) throw new RuntimeException('Missing FCM configuration.');
    require_once $keyfile;
    if (!defined('PJMC_FIREBASE_PRIVATE_KEY')) throw new RuntimeException('Missing FCM key.');
    $key=openssl_pkey_get_private(trim(str_replace('\\n',"\n",PJMC_FIREBASE_PRIVATE_KEY)));
    if ($key===false) throw new RuntimeException('Invalid FCM key.');
    $now=time(); $uri='https://oauth2.googleapis.com/token';
    $jwt=pjmcPushB64(pjmcPushJson(['alg'=>'RS256','typ'=>'JWT'])).'.'.pjmcPushB64(pjmcPushJson([
        'iss'=>'firebase-adminsdk-fbsvc@pjmc-student.iam.gserviceaccount.com',
        'scope'=>'https://www.googleapis.com/auth/firebase.messaging','aud'=>$uri,'iat'=>$now,'exp'=>$now+3600]));
    if (!openssl_sign($jwt,$signature,$key,OPENSSL_ALGO_SHA256)) throw new RuntimeException('FCM signature failed.');
    [$code,$res]=pjmcPushHttp($uri,http_build_query(['grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer','assertion'=>$jwt.'.'.pjmcPushB64($signature)]),['Content-Type: application/x-www-form-urlencoded'],3500);
    if ($code!==200 || empty($res['access_token'])) throw new RuntimeException('FCM authorization failed.');
    return $token=(string)$res['access_token'];
}
/* Smart Countdown — validate saved timer without changing the original link JSON. */
function pjmcPushTimer(array $r): ?array {
    $raw = (string)($r['link'] ?? '');
    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || !isset($decoded['timer'])) return null;
    require_once __DIR__ . '/notification_timer_helper.php';
    $timer = pjmcTimerFromLink($raw);
    if ($timer === null) return null;
    $parts = parse_url($timer['completion']['url']);
    if (strtolower($parts['host'] ?? '') !== 'shivamonline.gt.tc' ||
        (isset($parts['port']) && (int)$parts['port'] !== 443)) {
        throw new InvalidArgumentException('Invalid PJMC timer destination.');
    }
    pjmcTimerValidateWindow($timer, (int)$r['created_unix'], (int)$r['expires_unix'], true);
    return $timer;
}

/* Do not deliver an update after its original expiry. Deletes retain retry TTL. */
function pjmcPushAndroid(array $data): array {
    if ($data['event'] === 'notification_delete') {
        return ['priority'=>'NORMAL','ttl'=>'432000s'];
    }
    $remaining = (int)$data['expires_unix'] - time();
    if ($remaining <= 0) throw new RuntimeException('Notification expired before push.');
    return ['priority'=>'NORMAL','ttl'=>min(432000, $remaining).'s'];
}

function pjmcPushData(array $r): array {
    $delete=$r['operation']==='delete' || !empty($r['deleted_at']) || (int)$r['expires_unix']<=time();
    $d=['event'=>$delete?'notification_delete':'notification_update','type'=>'admin_notification',
        'notification_id'=>(string)$r['notification_id'],'student_id'=>(string)$r['student_id'],
        'revision'=>(string)$r['revision']];
    if (!$delete) {
        $d+=['title'=>(string)$r['title'],'message'=>(string)$r['message'],'link'=>(string)$r['link'],
            'image_url'=>(string)$r['image_url'],'created_unix'=>(string)$r['created_unix'],'expires_unix'=>(string)$r['expires_unix']];
        // The insert/edit handlers use the same conservative JSON size limit.
        // For a timer update never remove the link (which contains the timer) or photo.
        if (pjmcPushTimer($r) !== null) {
            if (strlen(pjmcPushJson($d)) > 3200) {
                throw new RuntimeException('Timer push exceeds the safe payload limit.');
            }
            return $d;
        }
        // A cancellation has no timer in the authoritative link; the newer revision
        // is still sent as an ordinary notification_update, not a notification_delete.
        // FCM data has a 4 KB limit. Oversized payloads become a safe summary;
        // the complete text, photo and links remain in the verified native inbox.
        if (strlen(pjmcPushJson($d))>3200) { $d['link']=''; $d['image_url']=''; }
        if (strlen(pjmcPushJson($d))>3200) { $d['message']='Notification updated. Open PJMC to view the full details.'; }
        if (strlen(pjmcPushJson($d))>3200) $d['title']='PJMC Student';
    }
    return $d;
}
function pjmcPushPending(PDO $conn): int {
    return (int)$conn->query('SELECT COUNT(*) FROM notification_firestore_outbox WHERE push_target_revision>push_sent_revision')->fetchColumn();
}
/** Run outside any mutation transaction; at most 8 seconds / 12 recipients per request. */
function pjmcPushFlush(PDO $conn, ?int $onlyId=null): array {
    $result=['accepted'=>0,'skipped'=>0,'failed'=>0];
    $start=microtime(true);
    try {
        $sql="SELECT o.notification_id,o.student_id,o.revision,o.operation,n.title,n.message,n.link,n.image_url,n.deleted_at,
            UNIX_TIMESTAMP(n.created_at) AS created_unix,
            UNIX_TIMESTAMP(LEAST(COALESCE(n.expires_at,DATE_ADD(n.created_at,INTERVAL 5 DAY)),DATE_ADD(n.created_at,INTERVAL 5 DAY))) AS expires_unix,
            s.fcm_token FROM notification_firestore_outbox o LEFT JOIN notifications n ON n.id=o.notification_id
            LEFT JOIN students s ON s.id=o.student_id
            WHERE o.push_target_revision=o.revision AND o.push_sent_revision<o.revision AND o.applied_revision=o.revision";
        $q=$conn->prepare($sql.($onlyId===null?'':' AND o.notification_id=?').' ORDER BY o.push_attempts,o.queued_at,o.notification_id,o.student_id LIMIT 12');
        $q->execute($onlyId===null?[]:[$onlyId]); $rows=$q->fetchAll(PDO::FETCH_ASSOC); $q->closeCursor();
        $ack=$conn->prepare('UPDATE notification_firestore_outbox SET push_sent_revision=?,push_attempts=push_attempts+1 WHERE notification_id=? AND student_id=? AND revision=? AND push_target_revision=? AND applied_revision=? AND push_sent_revision<?');
        $fail=$conn->prepare('UPDATE notification_firestore_outbox SET push_attempts=push_attempts+1 WHERE notification_id=? AND student_id=? AND revision=? AND push_sent_revision<revision');
        foreach ($rows as $r) {
            if (microtime(true)-$start>5.5) break;
            $id=(int)$r['notification_id']; $sid=(int)$r['student_id']; $rev=(int)$r['revision'];
            $device=trim((string)($r['fcm_token']??''));
            try {
                if ($device==='') { $result['skipped']++; }
                else {
                    $token=pjmcPushToken();
                    $remaining=(int)((8-(microtime(true)-$start))*1000);
                    if ($remaining<300) break;
                    $data=pjmcPushData($r);
                    [$code,$res]=pjmcPushHttp('https://fcm.googleapis.com/v1/projects/pjmc-student/messages:send',pjmcPushJson(['message'=>['token'=>$device,'android'=>pjmcPushAndroid($data),'data'=>$data]]),['Authorization: Bearer '.$token,'Content-Type: application/json'],min(2500,$remaining));
                    if ($code>=200 && $code<300 && !empty($res['name'])) $result['accepted']++;
                    else {
                        $unregistered=false;
                        foreach (($res['error']['details']??[]) as $detail) if (($detail['errorCode']??'')==='UNREGISTERED') $unregistered=true;
                        if (!$unregistered) throw new RuntimeException('FCM not accepted.');
                        $result['skipped']++;
                        $clear=$conn->prepare('UPDATE students SET fcm_token=NULL WHERE id=? AND fcm_token=?'); $clear->execute([$sid,$device]);
                    }
                }
                $ack->execute([$rev,$id,$sid,$rev,$rev,$rev,$rev]);
            } catch (Throwable $e) { $result['failed']++; $fail->execute([$id,$sid,$rev]); error_log('PJMC tray push not accepted; queued for retry.'); }
        }
    } catch (Throwable $e) { $result['failed']++; error_log('PJMC tray sync unavailable; verify configuration and SQL migration.'); }
    return $result;
}
function pjmcPushSummary(PDO $conn, ?int $id=null): string {
    $r=pjmcPushFlush($conn,$id);
    try { $pending=pjmcPushPending($conn); } catch (Throwable $e) { $pending='unknown'; }
    return ' | Tray FCM accepted: '.$r['accepted'].' | Skipped (no valid token): '.$r['skipped'].' | Push pending (all): '.$pending;
}
