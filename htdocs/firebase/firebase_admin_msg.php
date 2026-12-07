<?php
/* =========================================================
   PJMC FINAL FIREBASE ADMIN MESSAGES
   File: firebase_admin_msg.php

   Uses existing PHP Admin session: $_SESSION['admin_id']
   Firebase custom token is generated server-side.
   GET ?action=token is used for InfinityFree compatibility.

   Firestore structure used:
   chat_requests/{pairId}
   approvals/{pairId}
   conversations/admin__{studentUid}
   conversations/{pairId}
   conversations/{pairId}/messages/{messageId}
   typing/{conversationId}
========================================================= */

error_reporting(E_ALL);
ini_set('display_errors', '0');

/* =========================================================
   JSON RESPONSE HELPER
========================================================= */
function out_json(array $data, int $status = 200): void
{
    http_response_code($status);
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* Catch fatal PHP errors for action=push so DevTools gets the real reason
   instead of an empty HTTP 500 response. Do not expose credentials. */
if (isset($_GET['action']) && $_GET['action'] === 'push') {
    register_shutdown_function(static function (): void {
        $e = error_get_last();
        if (!$e) return;
        $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];
        if (!in_array($e['type'] ?? 0, $fatalTypes, true)) return;
        if (headers_sent()) return;
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'message' => 'PHP fatal error',
            'error' => basename((string)($e['file'] ?? '')) . ':' . (int)($e['line'] ?? 0) . ' — ' . (string)($e['message'] ?? '')
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    });
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* -------------------- Admin login -------------------- */
if (empty($_SESSION['admin_id'])) {
    if (isset($_GET['action']) && in_array($_GET['action'], ['token','push','message_reports'], true)) {
        out_json([
            'success' => false,
            'message' => 'Admin login required'
        ], 401);
    }

    header('Location: ../admin/login.php');
    exit;
}

require_once dirname(__DIR__) . '/config.php';

if (empty($_SESSION['pjmc_admin_report_csrf'])) {
    $_SESSION['pjmc_admin_report_csrf']=bin2hex(random_bytes(32));
}
if (($_GET['action'] ?? '') === 'message_reports') {
    header('Cache-Control: no-store');
    if ($_SERVER['REQUEST_METHOD']!=='POST') out_json(['error'=>'POST आवश्यक है।'],405);
    if (!hash_equals($_SESSION['pjmc_admin_report_csrf'], $_SERVER['HTTP_X_PJMC_REPORT']??'')) out_json(['error'=>'एडमिन पेज रीफ़्रेश करें।'],403);
    $adminId=(string)$_SESSION['admin_id'];
    session_write_close();
    $req=json_decode(file_get_contents('php://input',false,null,0,4097),true);
    $op=is_array($req)?($req['op']??''):'';
    try {
        if ($op==='update') {
            $id=filter_var($req['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            $from=$req['from']??''; $to=$req['to']??'';
            if (!$id || !in_array($from,['open','resolved','dismissed'],true) ||
                !in_array($to,['open','resolved','dismissed'],true) || $from===$to) out_json(['error'=>'अमान्य कार्रवाई।'],422);
            $stmt=$conn->prepare('UPDATE pjmc_chat_message_reports SET report_state=?, reviewed_at=UTC_TIMESTAMP(), reviewed_by=? WHERE id=? AND report_state=?');
            $stmt->execute([$to,$adminId,$id,$from]);
            if (!$stmt->rowCount()) out_json(['error'=>'रिपोर्ट की स्थिति बदल चुकी है। सूची रीफ़्रेश करें।'],409);
            out_json(['ok'=>true]);
        }
        if ($op!=='count' && $op!=='list') out_json(['error'=>'अमान्य अनुरोध।'],400);
        $count=(int)$conn->query("SELECT COUNT(*) FROM pjmc_chat_message_reports WHERE report_state='open'")->fetchColumn();
        if ($op==='count') out_json(['count'=>$count]);
        $state=$req['state']??'open';$before=filter_var($req['before']??0,FILTER_VALIDATE_INT);
        if (!in_array($state,['open','resolved','dismissed'],true) || $before===false || $before<0) out_json(['error'=>'अमान्य फ़िल्टर।'],422);
        $sql='SELECT r.id,r.reporter_id,r.conversation_id,r.message_id,r.sender_uid,r.category,r.note,r.message_text,r.media_name,r.media_url,r.message_type,
            r.created_at,r.report_state,r.reviewed_at,s.student_name AS reporter,s.class AS reporter_class,s.admission_no
            FROM pjmc_chat_message_reports r LEFT JOIN students s ON s.id=r.reporter_id WHERE r.report_state=?';
        $params=[$state];
        if ($before) {$sql.=' AND r.id<?';$params[]=$before;}
        $stmt=$conn->prepare($sql.' ORDER BY r.id DESC LIMIT 26');$stmt->execute($params);
        $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);$more=count($rows)>25;
        if ($more) array_pop($rows);
        out_json(['count'=>$count,'rows'=>$rows,'more'=>$more]);
    } catch (Throwable $e) {out_json(['error'=>'रिपोर्ट सूची उपलब्ध नहीं है। रिपोर्ट टेबल और डेटाबेस कनेक्शन जाँचें।'],503);}
}

/* =========================================================
   SERVER-SIDE ADMIN FCM PUSH - POST ?action=push
   Uses the SAME FCM project/credentials as the existing
   working Create Notification sender whenever possible.
========================================================= */
if (isset($_GET['action']) && $_GET['action'] === 'push') {
    try {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            throw new Exception('Only POST request allowed.');
        }

        $input = json_decode(file_get_contents('php://input') ?: '{}', true);
        if (!is_array($input)) $input = [];

        $targets = $input['targets'] ?? [];
        if (!is_array($targets)) $targets = [$targets];
        $targets = array_values(array_unique(array_filter(array_map('strval', $targets))));

        $body = trim((string)($input['body'] ?? ''));
        $title = trim((string)($input['title'] ?? 'PJMC Admin'));
        $cid = trim((string)($input['cid'] ?? ''));
        $messageId = trim((string)($input['messageId'] ?? ''));

        if ($body === '') throw new Exception('FCM body empty है.');
        if (!$targets) throw new Exception('कोई student recipient नहीं मिला.');

        $kind = in_array($input['type'] ?? '', ['announcement','broadcast'], true) ? $input['type'] : 'message';
        $announcementId = (string)($input['announcementId'] ?? '');
        session_write_close();
        $studentIds = [];
        foreach ($targets as $uid) {
            if (preg_match('/^student_(\d+)$/', $uid, $m)) {
                $studentIds[] = (int)$m[1];
            }
        }
        $studentIds = array_values(array_unique(array_filter($studentIds, static fn($v) => $v > 0)));
        if (!$studentIds) throw new Exception('Valid student UID नहीं मिला.');

        /* -----------------------------------------------------
           Resolve FCM credentials.
           1) Dedicated firebase_msg_fcm_config.php if present
           2) Existing known working notification sender files
           The private key never goes to the browser.
        ----------------------------------------------------- */
        $root = dirname(__DIR__);
        $candidates = [
            $root . '/firebase/firebase_msg_fcm_config.php',
            $root . '/private/firebase_msg_fcm_config.php',
            __DIR__ . '/firebase_msg_fcm_config.php',
            $root . '/admin/notification/insert_DATA_ONLY_FINAL.php',
            $root . '/admin/notification/insert_data_only_fixed.php',
            $root . '/admin/notification/insert_fcm_ready.php',
            $root . '/admin/notification/insert.php',
            $root . '/admin/notifications/insert_DATA_ONLY_FINAL.php',
            $root . '/admin/notifications/insert_data_only_fixed.php',
            $root . '/admin/notifications/insert_fcm_ready.php',
            $root . '/admin/notifications/insert.php'
        ];

        $projectId = '';
        $clientEmail = '';
        $privateKey = '';
        $credentialSource = '';

        $extractPhpScalar = static function(string $source, string $name): string {
            $_dummy='';
            $single = '/\$' . preg_quote($name, '/') . '\s*=\s*[\'\"]([^\'\"]*)[\'\"]\s*;/s';
            if (preg_match($single, $source, $m)) {
                return stripcslashes($m[1]);
            }
            $heredoc = '/\$' . preg_quote($name, '/') . '\s*=\s*<<<\'([A-Z0-9_]+)\'\s*\R(.*?)\R\1\s*;/s';
            if (preg_match($heredoc, $source, $m)) {
                return rtrim($m[2], "\r\n");
            }
            return '';
        };

        /* Prefer direct config files by including them in server context. */
        foreach (array_slice($candidates, 0, 3) as $cfg) {
            if (!is_file($cfg)) continue;
            $cfgSource = (string)@file_get_contents($cfg);
            if ($cfgSource !== '') {
                $m = [];
                if (preg_match('/\$firebaseProjectId\s*=\s*[\'\"]([^\'\"]+)[\'\"]\s*;/s', $cfgSource, $m)) $projectId = trim($m[1]);
                if (preg_match('/\$firebaseClientEmail\s*=\s*[\'\"]([^\'\"]+)[\'\"]\s*;/s', $cfgSource, $m)) $clientEmail = trim($m[1]);
                if (preg_match('/\$firebasePrivateKey\s*=\s*<<<\'([A-Z0-9_]+)\'\s*\R(.*?)\R\1\s*;/s', $cfgSource, $m)) $privateKey = rtrim($m[2], "\r\n");
                if ($privateKey === '' && preg_match('/\$firebasePrivateKey\s*=\s*[\'\"](.*?)[\'\"]\s*;/s', $cfgSource, $m)) $privateKey = stripcslashes($m[1]);
                if ($projectId !== '' && $clientEmail !== '' && $privateKey !== '') {
                    $credentialSource = $cfg;
                    break;
                }
            }
        }

        /* Fallback to the known working Create Notification sender. */
        if ($projectId === '' || $clientEmail === '' || $privateKey === '') {
            foreach (array_slice($candidates, 3) as $candidate) {
                if (!is_file($candidate)) continue;
                $source = (string)@file_get_contents($candidate);
                if ($source === '') continue;
                $p = $extractPhpScalar($source, 'firebaseProjectId');
                $e = $extractPhpScalar($source, 'firebaseClientEmail');
                $k = $extractPhpScalar($source, 'firebasePrivateKey');
                if ($p !== '' && $e !== '' && $k !== '') {
                    $projectId = $p;
                    $clientEmail = $e;
                    $privateKey = $k;
                    $credentialSource = $candidate;
                    break;
                }
            }
        }

        if ($projectId === '' || $clientEmail === '' || $privateKey === '') {
            throw new Exception('FCM configuration नहीं मिली. Existing Create Notification sender या firebase_msg_fcm_config.php जाँचें.');
        }

        $b64 = static function($v): string {
            return rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        };

        $now = time();
        $header = $b64(json_encode(['alg'=>'RS256','typ'=>'JWT'], JSON_UNESCAPED_SLASHES));
        $claim = $b64(json_encode([
            'iss'=>$clientEmail,
            'scope'=>'https://www.googleapis.com/auth/firebase.messaging',
            'aud'=>'https://oauth2.googleapis.com/token',
            'iat'=>$now,
            'exp'=>$now+3600
        ], JSON_UNESCAPED_SLASHES));
        $unsigned = $header.'.'.$claim;
        $signature='';
        $key = str_replace(["\\r\\n","\\n","\\r"], ["\n","\n","\r"], trim($privateKey));
        if (!openssl_sign($unsigned, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new Exception('Firebase JWT signature generate नहीं हुई.');
        }

        $oauth = curl_init('https://oauth2.googleapis.com/token');
        if ($oauth === false) throw new Exception('OAuth cURL initialize नहीं हुआ.');
        curl_setopt_array($oauth, [
            CURLOPT_POST=>true,
            CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_POSTFIELDS=>http_build_query([
                'grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'=>$unsigned.'.'.$b64($signature)
            ]),
            CURLOPT_HTTPHEADER=>['Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_TIMEOUT=>30
        ]);
        $oauthRaw = curl_exec($oauth);
        $oauthErr = curl_error($oauth);
        $oauthHttp = curl_getinfo($oauth, CURLINFO_HTTP_CODE);
        curl_close($oauth);
        if ($oauthRaw === false) throw new Exception('Google OAuth cURL error: '.$oauthErr);
        $oauthJson = json_decode($oauthRaw, true);
        if ($oauthHttp < 200 || $oauthHttp >= 300 || empty($oauthJson['access_token'])) {
            throw new Exception('Firebase OAuth failed. HTTP '.$oauthHttp.' : '.$oauthRaw);
        }
        $accessToken = $oauthJson['access_token'];

        $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
        $stmt = $conn->prepare("SELECT id, student_name, fcm_token FROM students WHERE id IN ($placeholders)");
        $stmt->execute($studentIds);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $found = 0; $missing = 0; $success = 0; $failed = 0; $details = [];
        $fcmUrl = 'https://fcm.googleapis.com/v1/projects/'.rawurlencode($projectId).'/messages:send';

        foreach ($rows as $row) {
            $found++;
            $studentId = (int)$row['id'];
            $token = trim((string)($row['fcm_token'] ?? ''));
            if ($token === '') {
                $missing++;
                $details[] = ['studentId'=>$studentId,'name'=>(string)$row['student_name'],'status'=>'NO_TOKEN'];
                continue;
            }

            $targetCid = $kind === 'broadcast' ? 'admin__student_'.$studentId : $cid;
            $targetLink = '/firebase/firebase_msg.php?' . ($kind === 'announcement' ? 'announcement='.rawurlencode($announcementId) : 'cid='.rawurlencode($targetCid));
            $payload = ['message'=>[
                'token'=>$token,
                'android'=>['priority'=>'HIGH'],
                'data'=>[
                    'title'=>$title,
                    'message'=>$body,
                    'icon'=>'ic_notification',
                    'link'=>$targetLink,
                    'image_url'=>'',
                    'cid'=>$targetCid,
                    'type'=>$kind,
                    'announcementId'=>$announcementId,
                    'messageId'=>$messageId,
                    'message_id'=>$messageId,
                    'button_url'=>$targetLink,
                    'button_text'=>'Open'
                ]
            ]];

            $ch = curl_init($fcmUrl);
            if ($ch === false) {
                $failed++;
                $details[]=['studentId'=>$studentId,'name'=>(string)$row['student_name'],'status'=>'CURL_INIT_ERROR'];
                continue;
            }
            curl_setopt_array($ch, [
                CURLOPT_POST=>true,
                CURLOPT_RETURNTRANSFER=>true,
                CURLOPT_POSTFIELDS=>json_encode($payload, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$accessToken,'Content-Type: application/json'],
                CURLOPT_TIMEOUT=>30
            ]);
            $raw = curl_exec($ch);
            $err = curl_error($ch);
            $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($raw === false) {
                $failed++;
                $details[]=['studentId'=>$studentId,'name'=>(string)$row['student_name'],'status'=>'CURL_ERROR','http'=>$http,'error'=>$err];
                continue;
            }

            if ($http >= 200 && $http < 300) {
                $success++;
                $details[]=['studentId'=>$studentId,'name'=>(string)$row['student_name'],'status'=>'SENT','http'=>$http];
            } else {
                $failed++;
                $lower=strtolower($raw);
                if (strpos($lower,'unregistered')!==false || strpos($lower,'registration-token-not-registered')!==false) {
                    $clear=$conn->prepare('UPDATE students SET fcm_token=NULL WHERE id=? AND fcm_token=? LIMIT 1');
                    $clear->execute([$studentId,$token]);
                }
                $details[]=['studentId'=>$studentId,'name'=>(string)$row['student_name'],'status'=>'FCM_FAILED','http'=>$http,'error'=>$raw];
            }
        }

        $detailsNote = $success.' sent, '.$failed.' failed, '.$missing.' without token.';
        out_json([
            'success'=>$success>0,
            'message'=>$success>0 ? ('FCM sent successfully. '.$detailsNote) : ('FCM failed. '.$detailsNote),
            'diagnostics'=>[
                'project'=>$projectId,
                'credentialSource'=>basename($credentialSource),
                'requested'=>count($studentIds),
                'found'=>$found,
                'missingToken'=>$missing,
                'sent'=>$success,
                'failed'=>$failed,
                'details'=>$details
            ]
        ], $success>0 ? 200 : 502);
    } catch (Throwable $e) {
        out_json([
            'success'=>false,
            'message'=>$e->getMessage(),
            'diagnostics'=>[
                'action'=>'push',
                'serverTime'=>date('c')
            ]
        ], 500);
    }
}

/* =========================================================
   FIREBASE ADMIN TOKEN - GET ?action=token
========================================================= */
if (isset($_GET['action']) && $_GET['action'] === 'token') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

    try {
        $serviceCandidates = [
            dirname(__DIR__) . '/private/firebase-service-account.json',
            dirname(__DIR__) . '/firebase-service-account.json',
            __DIR__ . '/private/firebase-service-account.json',
            __DIR__ . '/firebase-service-account.json'
        ];

        $serviceAccountFile = '';
        foreach ($serviceCandidates as $candidate) {
            if (is_file($candidate)) {
                $serviceAccountFile = $candidate;
                break;
            }
        }

        if ($serviceAccountFile === '') {
            throw new Exception('Firebase service account file not found.');
        }

        $json = file_get_contents($serviceAccountFile);
        if ($json === false) {
            throw new Exception('Unable to read Firebase service account.');
        }

        $serviceAccount = json_decode($json, true);
        if (!is_array($serviceAccount)) {
            throw new Exception('Invalid Firebase service account JSON.');
        }

        $clientEmail = trim((string)($serviceAccount['client_email'] ?? ''));
        $privateKey  = (string)($serviceAccount['private_key'] ?? '');

        if ($clientEmail === '' || $privateKey === '') {
            throw new Exception('Firebase service account credentials are incomplete.');
        }

        $base64Url = static function ($data): string {
            return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
        };

        $adminId = (string)$_SESSION['admin_id'];
        $adminUid = 'pjmc_admin_' . $adminId;
        $now = time();

        $header = [
            'alg' => 'RS256',
            'typ' => 'JWT'
        ];

        $payload = [
            'iss'   => $clientEmail,
            'sub'   => $clientEmail,
            'aud'   => 'https://identitytoolkit.googleapis.com/google.identity.identitytoolkit.v1.IdentityToolkit',
            'iat'   => $now,
            'exp'   => $now + 3600,
            'uid'    => $adminUid,
            'claims' => [
                'admin' => true
            ]
        ];

        $encodedHeader = $base64Url(json_encode($header, JSON_UNESCAPED_SLASHES));
        $encodedPayload = $base64Url(json_encode($payload, JSON_UNESCAPED_SLASHES));
        $unsigned = $encodedHeader . '.' . $encodedPayload;

        $signature = '';
        if (!openssl_sign($unsigned, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new Exception('Unable to sign Firebase custom token.');
        }

        echo json_encode([
            'success'  => true,
            'token'    => $unsigned . '.' . $base64Url($signature),
            'uid'      => $adminUid,
            'admin_id' => $adminId
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

/* =========================================================
   STUDENT DATA FROM EXISTING MYSQL TABLE
========================================================= */
$students = [];
try {
    $stmt = $conn->query("SELECT id, student_name, father_name, class, section, roll_no, admission_no, mobile, photo FROM students ORDER BY student_name ASC");
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $students = [];
}

$photoRoot = realpath(dirname(__DIR__) . '/uploads/students');
foreach ($students as &$s) {
    $s['photo_url'] = '../assets/images/default-usermsg.png';
    $raw = str_replace('\\', '/', trim((string)($s['photo'] ?? '')));
    if ($raw === '' || !$photoRoot) continue;
    $path = rawurldecode((string)parse_url($raw, PHP_URL_PATH));
    $parts = preg_split('~(?:^|/)uploads/students/~i', $path);
    $relative = count($parts) > 1 ? end($parts) : ltrim($path, '/');
    foreach (array_unique([$relative, basename($path)]) as $name) {
        if ($name === '' || strpos($name, "\0") !== false) continue;
        $resolved = realpath($photoRoot . '/' . $name);
        if ($resolved === false || strpos($resolved, $photoRoot . DIRECTORY_SEPARATOR) !== 0 || !is_file($resolved)) continue;
        $local = substr($resolved, strlen($photoRoot) + 1);
        $s['photo_url'] = '../uploads/students/' . implode('/', array_map('rawurlencode', explode(DIRECTORY_SEPARATOR, $local)));
        break;
    }
}
unset($s);
?>
<!doctype html>
<html lang="hi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#e7edf5">
<meta id="adminReportToken" content="<?=htmlspecialchars($_SESSION['pjmc_admin_report_csrf'],ENT_QUOTES,'UTF-8')?>">
<title>PJMC Admin Messages</title>
<style>
*{box-sizing:border-box}
html,body{margin:0;width:100%;height:100%;font-family:Arial,Helvetica,sans-serif}
body{overflow:hidden;background:#efeae2;color:#111b21}
button,input{font:inherit}button{border:0}
.app{height:100dvh;width:100%;display:flex;background:#fff}
.sidebar{width:420px;max-width:100%;display:flex;flex-direction:column;background:#fff;border-right:1px solid #d7dde0;position:relative;z-index:2}
.head{background:#075e54;color:#fff;padding:14px 16px;display:flex;align-items:center;justify-content:space-between;gap:10px}
.head-title{font-size:19px;font-weight:800}.head-sub{font-size:11px;opacity:.82;margin-top:2px}
.request-btn{background:rgba(255,255,255,.14);color:#fff;border:1px solid rgba(255,255,255,.2);padding:9px 12px;border-radius:18px;cursor:pointer;font-size:12px;font-weight:700;white-space:nowrap}
.search{padding:10px;background:#f0f2f5;border-bottom:1px solid #e2e6e8}
.search-box{height:42px;border-radius:22px;background:#fff;border:1px solid #e1e5e7;display:flex;align-items:center;padding:0 14px;gap:8px}.search-box input{border:0;outline:0;width:100%;background:transparent;font-size:14px}
.section{padding:8px 14px;background:#f7f8f9;color:#667781;font-size:11px;font-weight:800;border-bottom:1px solid #edf0f2;text-transform:uppercase;letter-spacing:.4px}
.list{flex:1;overflow:auto}.row{min-height:78px;display:flex;align-items:center;gap:12px;padding:10px 14px;border-bottom:1px solid #edf0f2;cursor:pointer}.row:hover{background:#f5f6f6}.row.active{background:#e9edef}
.avatar{width:54px;height:54px;flex:0 0 54px;border-radius:50%;object-fit:cover;background:#dfe5e7}
.info{min-width:0;flex:1}.top{display:flex;justify-content:space-between;gap:8px}.name{font-size:15px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.time{font-size:10px;color:#667781;white-space:nowrap}.preview{font-size:12px;color:#667781;margin-top:4px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.meta-line{font-size:9px;color:#8696a0;margin-top:4px}.badge{min-width:21px;height:21px;padding:0 6px;border-radius:11px;background:#25d366;color:#fff;display:grid;place-items:center;font-size:10px;font-weight:800}
.request-list{max-height:300px;overflow:auto;border-bottom:1px solid #dfe4e7;display:none}.request-card{padding:11px 14px;border-bottom:1px solid #edf0f2;background:#fff}.request-card:last-child{border-bottom:0}.request-title{font-size:13px;font-weight:700}.request-desc{font-size:11px;color:#667781;margin-top:4px;line-height:1.45}.request-actions{display:flex;gap:8px;margin-top:9px}.request-actions button{flex:1;padding:8px 10px;border-radius:9px;cursor:pointer;font-size:11px;font-weight:700}.approve{background:#075e54;color:#fff}.reject{background:#f1f3f4;color:#263238}.status{display:inline-block;font-size:9px;padding:3px 6px;border-radius:8px;margin-top:6px;font-weight:800}.status.pending{background:#fff4d6;color:#9a6700}.status.approved{background:#dcfce7;color:#166534}.status.rejected{background:#fee2e2;color:#991b1b}
.empty{padding:35px 20px;text-align:center;color:#667781;font-size:12px}.error{color:#c62828}
.panel{flex:1;min-width:0;display:flex;flex-direction:column;background:#efeae2;position:relative}.welcome{flex:1;display:flex;align-items:center;justify-content:center;text-align:center;background:#f0f2f5;color:#667781;padding:25px}.header{height:68px;flex:none;background:#f0f2f5;border-bottom:1px solid #d7dde0;display:none;align-items:center;padding:0 12px;gap:10px}.back{display:none;background:transparent;color:#54656f;font-size:28px;cursor:pointer}.havatar{width:44px;height:44px;border-radius:50%;object-fit:cover}.hname{font-size:16px;font-weight:800}.hsub{font-size:11px;color:#667781;margin-top:2px}
.messages{display:none;flex:1;overflow:auto;padding:18px 6%;background:#efeae2;background-image:radial-gradient(rgba(84,110,122,.08) 1px,transparent 1px);background-size:14px 14px}.msg{max-width:74%;padding:8px 10px 5px;border-radius:8px;margin:4px 0;box-shadow:0 1px 1px rgba(0,0,0,.06);word-break:break-word}.msg.student{margin-right:auto;background:#fff;border-top-left-radius:3px}.msg.admin{margin-left:auto;background:#d9fdd3;border-top-right-radius:3px}.msg-text{font-size:14px;line-height:1.45;white-space:pre-wrap}.msg-meta{font-size:9px;color:#667781;text-align:right;margin-top:3px}.ticks{color:#53bdeb;font-size:11px;letter-spacing:-2px;margin-left:4px}.typing{display:none;padding:4px 14px;background:#f0f2f5;color:#667781;font-size:11px}.composer{display:none;padding:9px;background:#f0f2f5;gap:8px}.input{flex:1;min-width:0;border:0;outline:0;border-radius:22px;padding:11px 15px;background:#fff}.send{width:44px;height:44px;flex:0 0 44px;border-radius:50%;background:#128c7e;color:#fff;font-size:18px;cursor:pointer}.send:disabled{opacity:.45;cursor:not-allowed}
.overlay{position:fixed;inset:0;background:rgba(0,0,0,.45);display:none;align-items:center;justify-content:center;padding:20px;z-index:30}.modal{width:min(430px,100%);background:#fff;border-radius:18px;padding:22px;box-shadow:0 15px 50px rgba(0,0,0,.25)}.modal h3{margin:0 0 8px}.modal p{margin:0;color:#54656f;line-height:1.5;font-size:13px}.modal-actions{display:flex;gap:9px;margin-top:16px}.modal-actions button{flex:1;padding:11px;border-radius:10px;cursor:pointer;font-weight:700}.close{background:#edf0f2}.ok{background:#075e54;color:#fff}
.broadcast-overlay,.announcement-admin-overlay{position:fixed;inset:0;background:rgba(0,0,0,.44);display:none;align-items:flex-end;justify-content:center;z-index:220}.broadcast-box,.announcement-admin-box{width:min(620px,100%);max-height:88vh;background:#fff;border-radius:18px 18px 0 0;overflow:hidden;display:flex;flex-direction:column;box-shadow:0 -14px 40px rgba(0,0,0,.2)}.broadcast-head{display:flex;align-items:center;justify-content:space-between;padding:14px 16px;border-bottom:1px solid #edf0f2}.broadcast-head b{font-size:15px}.broadcast-sub{font-size:10px;color:#667781;margin-top:3px}.broadcast-head button{background:transparent;font-size:24px;color:#54656f;cursor:pointer}.broadcast-tools{padding:10px 12px;background:#f0f2f5;display:flex;gap:8px;align-items:center;flex-wrap:wrap}.broadcast-tools select,.announcement-admin-row select{border:1px solid #d7dde0;border-radius:10px;background:#fff;padding:9px 10px;font-size:12px}.broadcast-tools label,.announcement-admin-row label{font-size:12px;color:#54656f}.broadcast-list{max-height:34vh;overflow:auto}.broadcast-item{display:flex;align-items:center;gap:9px;padding:9px 12px;border-bottom:1px solid #edf0f2}.broadcast-item img{width:40px;height:40px;border-radius:50%;object-fit:cover}.broadcast-item .bi-main{flex:1;min-width:0}.broadcast-item .bi-name{font-size:13px;font-weight:700}.broadcast-item .bi-sub{font-size:10px;color:#667781}.broadcast-box textarea,.announcement-admin-box textarea,.announcement-admin-box input{width:calc(100% - 24px);margin:10px 12px;border:1px solid #d7dde0;border-radius:10px;padding:10px;outline:0;font-size:13px;resize:vertical}.broadcast-box textarea{min-height:90px}.announcement-admin-box textarea{min-height:110px}.announcement-admin-row{display:flex;gap:18px;align-items:center;padding:4px 12px 8px}.broadcast-actions{display:flex;gap:8px;padding:10px 12px 14px;border-top:1px solid #edf0f2}.broadcast-actions button{flex:1;padding:11px;border-radius:10px;cursor:pointer;font-weight:700}.broadcast-actions button:last-child{background:#075e54;color:#fff}.announcement-admin-list{max-height:180px;overflow:auto;border-top:1px solid #edf0f2}.announcement-admin-card{padding:10px 12px;border-bottom:1px solid #edf0f2}.announcement-admin-card b{font-size:12px}.announcement-admin-card div{font-size:10px;color:#667781;margin-top:3px}.announcement-admin-card button{margin-top:6px;background:#f1f3f4;border-radius:8px;padding:6px 9px;font-size:10px;cursor:pointer}

@media(max-width:820px){.sidebar{width:100%}.panel{display:none}.app.mobile-chat .sidebar{display:none}.app.mobile-chat .panel{display:flex}.back{display:block}.msg{max-width:86%}}

.new-message-bar{position:absolute;right:16px;bottom:86px;z-index:35;display:none;background:#fff;border:1px solid #d7dde0;color:#075e54;border-radius:20px;padding:8px 13px;box-shadow:0 4px 14px rgba(0,0,0,.16);cursor:pointer;font-size:12px;font-weight:800}.notify-btn{background:transparent;color:#fff;font-size:19px;cursor:pointer;padding:5px;margin-left:auto}.chat-switch{display:flex;background:#e9edef;padding:4px;margin:0;border-bottom:1px solid #d9dee1}.chat-switch button{flex:1;border:0;background:transparent;padding:9px 10px;font-size:12px;font-weight:800;color:#54656f;cursor:pointer;border-radius:10px}.chat-switch button.active{background:#fff;color:#075e54;box-shadow:0 1px 3px rgba(0,0,0,.08)}
.row.pair{background:#fbfffb}.pair-tag{font-size:9px;color:#075e54;font-weight:800}.chat-tabs{display:flex;background:#075e54;padding:4px 8px;gap:4px;overflow:auto}.chat-tab{flex:0 0 auto;max-width:180px;background:rgba(255,255,255,.14);color:#fff;border-radius:12px;padding:6px 10px;font-size:10px;cursor:pointer;white-space:nowrap}.chat-tab.active{background:#fff;color:#075e54}.msg{position:relative;user-select:none;-webkit-user-select:none}.msg.deleted{font-style:italic;color:#667781;background:#f7f8f8!important}.reply-quote{border-left:4px solid #128c7e;background:rgba(18,140,126,.08);padding:5px 8px;border-radius:5px;margin-bottom:5px;font-size:11px;color:#54656f}.reply-quote b{display:block;color:#075e54;margin-bottom:2px}.typing-wrap{display:flex;align-items:center;gap:7px;max-width:78%;padding:7px 10px;margin:5px 0;background:#fff;border-radius:10px;box-shadow:0 1px 1px rgba(0,0,0,.08);font-size:12px;color:#54656f}.typing-dots{display:flex;gap:3px;align-items:flex-end;height:16px}.typing-dots i{width:5px;height:5px;border-radius:50%;background:#667781;animation:typingWave 1s infinite ease-in-out}.typing-dots i:nth-child(2){animation-delay:.15s}.typing-dots i:nth-child(3){animation-delay:.3s}@keyframes typingWave{0%,60%,100%{transform:translateY(0);opacity:.55}30%{transform:translateY(-5px);opacity:1}}.action-sheet-backdrop{position:fixed;inset:0;background:rgba(0,0,0,.34);display:none;align-items:flex-end;z-index:100}.action-sheet{width:100%;max-width:520px;margin:auto auto 0;background:#fff;border-radius:18px 18px 0 0;padding:8px 10px 14px;box-shadow:0 -10px 35px rgba(0,0,0,.2);animation:sheetUp .18s ease-out}@keyframes sheetUp{from{transform:translateY(100%)}to{transform:translateY(0)}}.action-sheet-title{font-size:12px;color:#667781;padding:10px 12px;border-bottom:1px solid #edf0f2}.action-sheet button{display:block;width:100%;text-align:left;background:#fff;padding:14px 12px;border-bottom:1px solid #f0f2f5;cursor:pointer;font-size:14px}.action-sheet .danger{color:#d32f2f}.action-sheet .cancel{color:#54656f}
.reply-bar{display:none;align-items:center;gap:8px;padding:7px 10px;background:#e9edef;border-left:4px solid #128c7e}.reply-bar .reply-body{flex:1;min-width:0}.reply-bar .reply-title{font-size:11px;color:#075e54;font-weight:700}.reply-bar .reply-text{font-size:11px;color:#54656f;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.reply-bar button{background:transparent;font-size:20px;color:#667781;cursor:pointer}.header-menu-btn{margin-left:auto;background:transparent;color:#fff;font-size:24px;cursor:pointer;padding:5px}.admin-dot{width:7px;height:7px;border-radius:50%;display:inline-block;margin-right:5px}.admin-dot.on{background:#25d366}.admin-dot.off{background:#a7afb4}
.attach-btn{width:42px;height:42px;border-radius:50%;background:#fff;color:#54656f;font-size:25px;cursor:pointer;flex:0 0 42px;transform:rotate(45deg)}
.file-preview{padding:7px 10px;background:#f0f2f5;border-top:1px solid #dde2e5}.file-preview .fp-box{display:flex;align-items:center;gap:8px;background:#fff;border-radius:10px;padding:7px 9px;font-size:12px}.file-preview img{width:44px;height:44px;object-fit:cover;border-radius:7px}.file-preview button{margin-left:auto;background:transparent;font-size:19px;color:#c62828;cursor:pointer}
.attachment-sheet-backdrop{position:fixed;inset:0;background:rgba(0,0,0,.35);display:none;align-items:flex-end;z-index:120}.attachment-sheet{width:min(520px,100%);margin:auto auto 0;background:#fff;border-radius:18px 18px 0 0;padding:8px 10px 14px;box-shadow:0 -10px 35px rgba(0,0,0,.2);animation:sheetUp .18s ease-out}.attachment-title{font-size:12px;color:#667781;padding:10px 12px;border-bottom:1px solid #edf0f2}.attachment-sheet button{display:block;width:100%;text-align:left;background:#fff;padding:14px 12px;border-bottom:1px solid #f0f2f5;cursor:pointer;font-size:14px}
.media-image{max-width:270px;max-height:300px;border-radius:9px;display:block}.media-video{max-width:300px;max-height:320px;border-radius:9px;display:block}.media-file{display:flex;align-items:center;gap:10px;min-width:190px;padding:8px;border-radius:8px;background:rgba(255,255,255,.55);text-decoration:none;color:#111b21}.media-file .file-icon{font-size:26px}.media-audio{width:260px;max-width:100%}.ticks{font-size:11px;margin-left:3px;color:#667781}.ticks.seen{color:#53bdeb}
.emoji-btn{width:42px;height:42px;border-radius:50%;background:#fff;color:#54656f;font-size:22px;cursor:pointer;flex:0 0 42px}.mic-btn{width:42px;height:42px;border-radius:50%;background:#128c7e;color:#fff;font-size:18px;cursor:pointer;flex:0 0 42px}.mic-btn.recording{background:#d32f2f;animation:micPulse 1s infinite}@keyframes micPulse{0%,100%{box-shadow:0 0 0 0 rgba(211,47,47,.22)}50%{box-shadow:0 0 0 8px rgba(211,47,47,0)}}
.recording-bar{display:none;align-items:center;gap:9px;padding:7px 10px;background:#fff1f1;border-top:1px solid #f1caca;color:#b71c1c;font-size:12px}.recording-dot{width:8px;height:8px;border-radius:50%;background:#d32f2f;animation:recBlink 1s infinite}@keyframes recBlink{50%{opacity:.3}}.recording-time{font-variant-numeric:tabular-nums;font-weight:800}.recording-stop{margin-left:auto;background:#d32f2f;color:#fff;padding:7px 10px;border-radius:8px;cursor:pointer}.emoji-picker{display:none;padding:8px 10px;background:#fff;border-top:1px solid #dde2e5;gap:5px;flex-wrap:wrap;max-height:130px;overflow:auto}.emoji-picker button{background:#f5f6f6;border:0;border-radius:10px;font-size:23px;width:40px;height:38px;cursor:pointer}.reaction-row{display:flex;gap:4px;margin-top:5px;flex-wrap:wrap}.reaction-pill{border:1px solid #d7dde0;background:#fff;border-radius:12px;padding:2px 7px;font-size:11px;cursor:pointer}.forwarded-label{font-size:10px;color:#667781;font-style:italic;margin-bottom:4px}.forward-overlay{position:fixed;inset:0;background:rgba(0,0,0,.45);display:none;align-items:flex-end;justify-content:center;z-index:140}.forward-box{width:min(520px,100%);max-height:82vh;background:#fff;border-radius:18px 18px 0 0;overflow:hidden;display:flex;flex-direction:column}.forward-head{padding:13px 15px;border-bottom:1px solid #edf0f2;display:flex;justify-content:space-between;align-items:center}.forward-head b{font-size:14px}.forward-close{background:transparent;font-size:22px;cursor:pointer}.forward-search{padding:9px 12px;background:#f0f2f5}.forward-search input{width:100%;border:0;border-radius:20px;padding:10px 13px;outline:0}.forward-list{overflow:auto}.forward-item{display:flex;align-items:center;gap:10px;padding:10px 14px;border-bottom:1px solid #edf0f2;cursor:pointer}.forward-item:hover{background:#f5f6f6}.forward-item img{width:46px;height:46px;border-radius:50%;object-fit:cover}.forward-item .fi-main{min-width:0;flex:1}.forward-item .fi-name{font-size:13px;font-weight:700}.forward-item .fi-sub{font-size:11px;color:#667781;margin-top:2px}
.message-reaction-picker{display:none;position:fixed;inset:0;background:rgba(0,0,0,.2);align-items:flex-end;justify-content:center;z-index:130}.reaction-sheet{width:min(420px,100%);background:#fff;border-radius:18px 18px 0 0;padding:12px}.reaction-title{font-size:12px;color:#667781;margin-bottom:8px}.reaction-grid{display:flex;justify-content:space-around;gap:8px}.reaction-grid button{background:#f5f6f6;border:0;border-radius:14px;font-size:28px;width:50px;height:48px;cursor:pointer}


@media(max-width:820px){.chat-tabs{display:flex}.messages{padding:12px 10px}.msg{max-width:88%}}


.pj-report-dialog{box-sizing:border-box;width:min(92vw,490px);max-height:86dvh;padding:20px;border:1px solid #d1deee;border-radius:20px;background:linear-gradient(140deg,#fff,#edf3fa);color:#223650;box-shadow:0 18px 65px #15234140;overflow:auto;font:15px/1.45 system-ui,sans-serif}
.pj-report-dialog::backdrop{background:#18283e80;backdrop-filter:blur(5px)}.pj-report-dialog h2{margin:0 0 12px;font-size:20px}.pj-report-dialog label{display:block;margin:10px 0 4px;font-weight:600}
.pj-report-dialog select,.pj-report-dialog textarea{border:1px solid #c6d5e6;border-radius:10px;background:#fff;color:#233b58;padding:8px;max-width:100%;font:inherit}.pj-report-dialog textarea{width:100%;box-sizing:border-box;resize:vertical}
.pj-report-dialog blockquote{margin:9px 0;padding:7px 11px;background:#e4edf7;border-inline-start:3px solid #587db0;white-space:pre-wrap;overflow-wrap:anywhere;max-height:35dvh;overflow:auto}
.pj-report-dialog button,.report-entry{font:inherit;cursor:pointer;border:1px solid #c8d7e9;border-radius:10px;padding:7px 12px;background:white;color:#284a73}.pj-report-dialog button:disabled{opacity:.5}
.pj-report-dialog .report-primary{color:#fff;background:#365d97}.report-buttons{display:flex;flex-wrap:wrap;gap:7px;margin-top:10px}.pj-report-dialog output{display:block;color:#495d74;font-size:13px;margin:7px 0}.pj-report-dialog [hidden]{display:none!important}
.report-entry{margin:4px 10px;text-align:left;font-size:13px;font-weight:650}.report-card{padding:12px 0;border-bottom:1px solid #ccd9e7}.report-card h3,.report-card p{margin:4px 0}.report-card h3{font-size:16px}.report-card p,.report-card a{overflow-wrap:anywhere}.report-card small{display:block;color:#53667c}.report-card a{color:#225e96}

:root{--ink:#202f49;--muted:#516580;--blue:#384f9a;--line:#cbd6e6;--pane:rgba(248,251,255,.84);--lift:0 8px 24px #344a7214}
[hidden]{display:none!important}
html,body{font-family:system-ui,"Noto Sans Devanagari",sans-serif;color:var(--ink);background:#e7edf5}
.app{padding:12px;gap:10px;background:radial-gradient(ellipse at 88% 16%,#d9e8ff,transparent 42%),linear-gradient(150deg,#f0f4f9,#e2e9f2 65%,#e5edf6)}
.sidebar,.panel{min-height:0;overflow:hidden;border-radius:23px;border:1px solid #ffffffdf;background:var(--pane);box-shadow:var(--lift),inset 0 0 0 1px #cfd8e65e}
.sidebar{width:clamp(315px,30vw,430px);flex-shrink:0}
.head,.header,.composer,.queues,.chat-switch,.thread-tools,.thread-finder{flex-shrink:0}
.head{padding:18px 16px 11px;justify-content:initial;gap:9px;color:var(--ink);background:transparent}
.brand-mark,.welcome-mark{display:grid;place-items:center;color:var(--blue);background:linear-gradient(150deg,#fff,#d8e4f6);border:1px solid #fff;box-shadow:2px 4px 11px #43598022;border-radius:14px}
.brand-mark{width:44px;height:44px;flex:none}.brand-copy{flex:1;min-width:0}.head-title{font-size:18px;letter-spacing:-.4px}.head-sub{color:var(--muted);font-size:12px;opacity:1}
.ico{width:20px;height:20px;stroke:currentColor;stroke-width:1.7;fill:none;stroke-linecap:round;stroke-linejoin:round;vertical-align:middle;pointer-events:none}
.head .notify-btn,.head .request-btn,.header .icon-btn,.header .back,.header-menu-btn,.profile-button,.composer button{margin:0;display:inline-grid;place-items:center;padding:0;min-width:38px;width:38px;height:38px;border-radius:12px;border:1px solid #d6e0ee;background:#f9fbff;color:#38517a;cursor:pointer;flex-shrink:0}
.head .notify-btn[aria-pressed=true]{background:#e1ebff;color:#27458c}
.queues{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:6px;padding:3px 12px 10px}
.queues button{display:flex;align-items:center;justify-content:center;gap:5px;padding:8px 2px;border:1px solid #d1dcee;border-radius:12px;background:linear-gradient(170deg,#fff,#eaf0fa);color:#33496d;font-size:12px;font-weight:650;cursor:pointer}
.queues button[aria-expanded=true]{outline:2px solid #899fc7}.queues span{font-variant-numeric:tabular-nums;color:#3f5296;background:#e0e7fa;border-radius:7px;padding:1px 5px}
.chat-switch{display:flex;margin:2px 12px 0;padding:4px;gap:3px;background:#e2e9f2;border-radius:14px;border:0}
.chat-switch button,.chat-tab{background:transparent;color:#435773;border:0;flex:1;min-width:0;border-radius:10px;cursor:pointer}
.chat-switch button.active,.chat-tab.active{background:#fff;color:#30478b;box-shadow:0 2px 7px #4d648323}
.search,.section,.chat-tabs{background:transparent;border:0}.search{padding:12px 12px 4px}.search-box,.input{background:#fff;border:1px solid var(--line);color:var(--ink)}
.section{font-size:11px;padding:12px 16px 5px;color:var(--muted)}.list{padding:4px 7px 9px;min-height:0}
.row,.row.pair{padding:9px 10px;min-height:70px;border-radius:14px;background:transparent;border:1px solid transparent}
.row:hover,.row:focus-visible{background:#edf2fa}.row.active,.row.pair.active{background:linear-gradient(110deg,#e1ebfc,#f6faff);border-color:#c5d5ed}.avatar,.havatar{object-fit:cover;border:2px solid white;box-shadow:0 2px 7px #38537c24}.avatar{width:46px;height:46px;flex-basis:46px}
.name,.hname{color:var(--ink)}.time,.preview,.meta-line,.hsub,.pair-tag,.empty{color:var(--muted)}.badge{background:#4d65a9}.badge.unread-dot{min-width:9px;width:9px;height:9px;padding:0}
.request-list{max-height:min(34dvh,320px);background:#f0f5fb}.request-card{margin:7px 10px;border:1px solid var(--line);border-radius:13px}
.panel{background:radial-gradient(ellipse at 90% 20%,#e1ecfb 0,transparent 52%),linear-gradient(125deg,#edf2f7,#e5eaf3)}
.welcome{color:var(--muted);background:transparent}.welcome h2{color:var(--ink);font-size:clamp(23px,3vw,34px);letter-spacing:-.03em;margin:16px 0 7px}.welcome p{margin:0;font-size:14px}.welcome-mark{width:74px;height:74px;margin:auto;border-radius:23px}.welcome-mark .ico{width:33px;height:33px}
.header,.composer,.thread-finder{background:var(--pane);backdrop-filter:blur(14px);border-color:var(--line)}
.header{gap:9px;height:auto;min-height:65px;padding:10px 15px}.header .back{display:none}.header .profile-button{border:0;border-radius:50%;height:44px;width:44px;background:transparent}.havatar{width:44px;height:44px;margin:0}.contact-name{flex:1;min-width:0}.hname,.hsub{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.hname{font-size:16px}.hsub{font-size:12px}
.chat-tabs{padding:5px 12px;gap:5px;border-bottom:1px solid #d5dfed}.chat-tab{flex:0 1 auto;color:#40567b;background:#e3eaf5;text-overflow:ellipsis;overflow:hidden}
.thread-tools{text-align:center}.older{color:var(--blue);background:#f7faff;border:1px solid var(--line);border-radius:18px;margin:5px auto;padding:5px 14px;font-size:12px;cursor:pointer}
.thread-finder{display:flex;align-items:center;gap:4px;padding:7px 12px;border-bottom:1px solid var(--line)}.thread-finder input{flex:1;min-width:40px;border:1px solid var(--line);border-radius:12px;padding:8px;background:#fff}.thread-finder button,.profile-close{border-radius:9px;background:#e4ecf9;color:var(--ink);min-width:32px;min-height:32px;cursor:pointer}.thread-finder output{font-size:11px;white-space:nowrap}
.messages{min-height:0;background:transparent;padding:14px clamp(12px,3.5vw,62px);overscroll-behavior:contain;overflow-anchor:none}
.msg{width:fit-content;min-width:65px;max-width:min(76%,640px);margin-block:6px;padding:8px 12px 5px;border:1px solid #d0dced;border-radius:17px;box-shadow:0 2px 7px #384e7510}
.msg.student{background:#fcfdff;border-top-left-radius:5px}.msg.admin{background:linear-gradient(135deg,#e1ebff,#dce9f8);border-color:#c3d4ed;border-top-right-radius:5px}
.msg-text{font-size:15px;line-height:1.48}.msg-meta{font-size:10px;color:#53667e}.ticks{color:#52667c}.ticks.seen{color:#1866b5}.msg.match{outline:2px solid #d4a33d}.msg.current-match{outline:3px solid #ad7500}.peer-name{font-weight:700;color:#415b90;font-size:12px;margin-bottom:4px}
.day-label{width:fit-content;margin:10px auto;padding:3px 10px;background:#f7faffd9;border:1px solid #dbe2ee;border-radius:16px;color:#536780;font-size:11px}
.media-image,.media-video,.media-audio,.media-file{max-width:min(100%,340px);min-width:0}.media-image,.media-video{border-radius:11px}.media-file{overflow-wrap:anywhere}
.composer{align-items:center;padding:9px 12px;gap:7px;border-top:1px solid var(--line)}.composer .attach-btn{transform:none}.composer .send{background:#435da1;color:#fff}.composer .input{min-height:42px}
.reply-bar,.file-preview{background:#ecf2fb;border-color:#7894ba}.pj-report-dialog,.profile-dialog,.modal,.broadcast-box,.announcement-admin-box,.action-sheet,.attachment-sheet,.forward-box,.reaction-sheet{background:linear-gradient(145deg,#fff,#edf3fc);color:var(--ink);border:1px solid #d1dceb;box-shadow:0 16px 54px #1c335333}
.overlay{z-index:500}.profile-dialog{width:min(92vw,435px);border-radius:20px;padding:18px;color:var(--ink);max-height:85dvh;overflow:auto}.profile-dialog::backdrop{background:#23385466;backdrop-filter:blur(4px)}.profile-dialog header{display:flex;align-items:center;justify-content:space-between}.profile-dialog h2{margin:0;font-size:19px}.student-summary{margin-top:12px;padding:12px;border-radius:14px;background:#ffffffb8;border:1px solid var(--line)}.student-summary h3{margin:0 0 8px;font-size:16px}.student-summary dl{display:grid;grid-template-columns:auto 1fr;gap:5px 15px;margin:0;font-size:13px}.student-summary dt{color:var(--muted)}.student-summary dd{margin:0;overflow-wrap:anywhere}
:focus-visible{outline:3px solid #5871b5;outline-offset:2px}
@media(max-width:820px){.app{padding:0;gap:0}.sidebar,.panel{width:100%;border-radius:0;border:0}.header .back{display:grid}.messages{padding:10px 12px}.msg{max-width:87%}.composer{padding-bottom:max(8px,env(safe-area-inset-bottom))}.head{padding-top:max(14px,env(safe-area-inset-top))}}
@media(max-width:375px){.head{padding-inline:10px;gap:5px}.brand-mark{width:34px;height:34px}.header{padding-inline:6px;gap:5px}.composer{gap:4px;padding-inline:5px}.composer button{min-width:32px;width:32px;flex-basis:32px}.thread-finder{padding-inline:5px}}

</style>
</head>
<body>
<div class="app" id="app">
  <aside class="sidebar">
    <div class="head"><span class="brand-mark"><svg class="ico" aria-hidden="true" viewBox="0 0 24 24"><path d="M20 13a4 4 0 0 1-4 4H9l-5 4v-4a4 4 0 0 1-2-3V7a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4z"/><path d="M7 8h8M7 12h5"/></svg></span><div class="brand-copy"><div class="head-title">PJMC Chat</div><div class="head-sub">एडमिन पैनल</div></div><button class="notify-btn" type="button" id="notifyBtn" title="डेस्कटॉप सूचनाएँ" aria-label="डेस्कटॉप सूचनाएँ"><svg class="ico" aria-hidden="true" viewBox="0 0 24 24"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9zM10 21h4"/></svg></button><button class="request-btn" type="button" id="broadcastBtn" title="ब्रॉडकास्ट भेजें" aria-label="ब्रॉडकास्ट भेजें"><svg class="ico" aria-hidden="true" viewBox="0 0 24 24"><path d="M3 10v4h4l11 5V5L7 10zM7 14l2 6h3l-2-5M21 9v6"/></svg></button><button class="request-btn" type="button" id="adminAnnouncementBtn" title="घोषणाएँ" aria-label="घोषणाएँ"><svg class="ico" aria-hidden="true" viewBox="0 0 24 24"><rect x="4" y="3" width="16" height="18" rx="3"/><path d="M8 8h8M8 12h8M8 16h5"/></svg></button></div>
    <div class="queues" aria-label="एडमिन कार्य">
      <button type="button" id="requestToggle" aria-controls="requestList" aria-expanded="false">अनुरोध <span id="requestCount">0</span></button>
      <button type="button" id="statusToggle" aria-controls="statusRequestList" aria-expanded="false">स्टेटस <span id="statusCount">0</span></button>
      <button type="button" id="adminReportsOpen">रिपोर्ट्स <span id="adminReportCount">…</span></button>
    </div>
    <div class="chat-switch"><button id="messagesMode" class="active" type="button">मैसेज</button><button id="studentsMode" type="button">छात्र</button><button id="studentChatsMode" type="button">छात्र चैट</button></div>
    <div class="search"><div class="search-box"><svg class="ico" aria-hidden="true" viewBox="0 0 24 24"><circle cx="10" cy="10" r="6.5"/><path d="m15 15 5 5"/></svg><input id="search" aria-label="छात्र या चैट खोजें" type="search" placeholder="छात्र या चैट खोजें…" autocomplete="off"></div></div>
    <div class="request-list" id="requestList"></div><div class="request-list" id="statusRequestList"></div>

    <div class="section" id="sideTitle">Messages</div>
    <div class="list" id="studentList"><div class="empty">Messages loading...</div></div>
  </aside>

  <main class="panel">
    <div class="welcome" id="welcome"><div><span class="welcome-mark"><svg class="ico" aria-hidden="true" viewBox="0 0 24 24"><path d="M20 13a4 4 0 0 1-4 4H9l-5 4v-4a4 4 0 0 1-2-3V7a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4z"/><path d="M7 8h8M7 12h5"/></svg></span><h2>मैसेज</h2><p>बातचीत खोलने के लिए सूची से कोई चैट चुनें।</p></div></div>
    <div class="header" id="header"><button class="back" id="back" type="button" aria-label="चैट सूची पर लौटें">‹</button><button class="profile-button" id="profileOpen" type="button" title="छात्र विवरण" aria-label="छात्र विवरण खोलें"><img class="havatar" id="havatar" alt=""></button><div class="contact-name"><div class="hname" id="hname"></div><div class="hsub" id="hsub"></div></div><button class="icon-btn" type="button" id="findToggle" title="चैट में खोजें" aria-label="चैट में खोजें"><svg class="ico" aria-hidden="true" viewBox="0 0 24 24"><circle cx="10" cy="10" r="6.5"/><path d="m15 15 5 5"/></svg></button><button class="header-menu-btn" type="button" id="headerMenuBtn" title="अपनी चैट हिस्ट्री साफ़ करें" aria-label="अपनी चैट हिस्ट्री साफ़ करें"><svg class="ico" aria-hidden="true" viewBox="0 0 24 24"><path d="M3 6h18M7 6l1 14h8l1-14M9 6V3h6v3M10 10v6M14 10v6"/></svg></button></div>
    <div class="chat-tabs" id="chatTabs"></div>
    <div class="thread-finder" id="threadFinder" role="search" hidden><input id="threadQuery" type="search" aria-label="लोड हुए मैसेज में खोजें" placeholder="लोड हुए मैसेज में खोजें…"><output id="threadCount" aria-live="polite"></output><button type="button" id="findPrev" aria-label="पिछला परिणाम">↑</button><button type="button" id="findNext" aria-label="अगला परिणाम">↓</button><button type="button" id="findClose" aria-label="खोज बंद करें">×</button></div>
    <div class="thread-tools"><button class="older" type="button" id="settingsRetry" hidden>चैट के निजी फ़िल्टर की पुष्टि नहीं हुई · फिर जाँचें</button><button class="older" type="button" id="olderMessages" hidden>↑ पुराने मैसेज</button></div>
    <div class="messages" id="messages"><div class="typing-wrap" id="typing" style="display:none"><div class="typing-dots"><i></i><i></i><i></i></div><span>typing...</span></div></div><button class="new-message-bar" id="newMessageBar" type="button">↓ New message</button>
    <div class="reply-bar" id="replyBar"><div class="reply-body"><div class="reply-title" id="replyTitle">Reply</div><div class="reply-text" id="replyText"></div></div><button id="replyCancel" type="button">×</button></div>
    <div class="emoji-picker" id="emojiPicker"></div>
    <div class="recording-bar" id="recordingBar"><span class="recording-dot"></span><span>Recording</span><span class="recording-time" id="recordingTime">00:00</span><button class="recording-stop" id="recordingStop" type="button">Stop</button></div>
    <div class="composer" id="composer"><button class="attach-btn" id="attachBtn" type="button" aria-label="फ़ाइल जोड़ें"><svg class="ico" aria-hidden="true" viewBox="0 0 24 24"><path d="m9 13 6-6a3 3 0 0 1 4 4l-8 8a5 5 0 0 1-7-7l9-9M7 14l7-7"/></svg></button><button class="emoji-btn" id="emojiBtn" type="button" aria-label="इमोजी चुनें">☺</button><input class="input" id="input" type="text" aria-label="मैसेज" placeholder="मैसेज लिखें…" autocomplete="off"><button class="mic-btn" id="micBtn" type="button" aria-label="वॉइस मैसेज रिकॉर्ड करें">🎙</button><button class="send" id="send" type="button" aria-label="मैसेज भेजें" disabled>➤</button></div>
    <input id="fileInput" type="file" hidden accept="image/*,video/*,.pdf,.txt,.zip,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.mp3,.wav,.ogg,.m4a,.webm">
    <input id="cameraInput" type="file" hidden accept="image/*" capture="environment">
    <div class="attachment-sheet-backdrop" id="attachmentSheet"><div class="attachment-sheet"><div class="attachment-title">Attach</div><button type="button" data-pick="camera">📷 Camera</button><button type="button" data-pick="gallery">🖼 Photo / Video</button><button type="button" data-pick="gif">🎞 GIF</button><button type="button" data-pick="document">📄 Document / PDF</button><button type="button" data-pick="voice">🎙 Record Voice</button><button type="button" data-pick="audio">🎧 Audio File</button><button type="button" id="attachCancel">Cancel</button></div></div>
    <div class="file-preview" id="filePreview" style="display:none"></div>
  </main>
</div>
<div class="action-sheet-backdrop" id="messageActions"><div class="action-sheet"><div class="action-sheet-title" id="messageActionTitle">Message</div><button id="actionReply" type="button">↩ Reply</button><button id="actionReact" type="button">😀 React</button><button id="actionForward" type="button">↗ Forward</button><button id="actionStar" type="button">☆ Star / Unstar</button><button id="actionPin" type="button">📌 Pin / Unpin</button><button id="actionEdit" type="button">✏️ Edit message</button><button id="actionDeleteMe" type="button">🗑 Delete for me</button><button id="actionDeleteEveryone" class="danger" type="button">🗑 Delete for everyone</button><button id="actionCancel" class="cancel" type="button">Cancel</button></div></div>
<div class="action-sheet-backdrop" id="clearActions"><div style="max-width:380px;margin:auto;background:#fff;border-radius:18px;padding:20px;box-shadow:0 18px 50px rgba(0,0,0,.28)"><h3 style="margin:0 0 8px">Clear chat?</h3><p style="margin:0;color:#667781;font-size:13px;line-height:1.5">यह chat केवल आपकी admin view से clear होगी।</p><div style="display:flex;gap:9px;margin-top:18px"><button id="clearCancel" class="close" style="flex:1;padding:11px;border-radius:10px">Cancel</button><button id="clearConfirm" class="ok" style="flex:1;padding:11px;border-radius:10px">Clear chat</button></div></div></div>

<div class="message-reaction-picker" id="reactionPicker"><div class="reaction-sheet"><div class="reaction-title">Message reaction</div><div class="reaction-grid"><button data-reaction="❤️">❤️</button><button data-reaction="👍">👍</button><button data-reaction="😂">😂</button><button data-reaction="😮">😮</button><button data-reaction="😢">😢</button><button data-reaction="🙏">🙏</button></div></div></div>
<div class="forward-overlay" id="forwardOverlay"><div class="forward-box"><div class="forward-head"><b>Forward message</b><button class="forward-close" id="forwardClose" type="button">×</button></div><div class="forward-search"><input id="forwardSearch" type="search" placeholder="Student / Chat खोजें..." autocomplete="off"></div><div class="forward-list" id="forwardList"></div></div></div>
<div class="broadcast-overlay" id="broadcastOverlay"><div class="broadcast-box"><div class="broadcast-head"><div><b>Broadcast Message</b><div class="broadcast-sub">Selected students को एक साथ message भेजें</div></div><button id="broadcastClose" type="button">×</button></div><div class="broadcast-tools"><select id="broadcastClass"><option value="">All Classes</option></select><select id="broadcastSection"><option value="">All Sections</option></select><label><input id="broadcastSelectAll" type="checkbox"> Select visible</label></div><div class="broadcast-list" id="broadcastList"></div><textarea id="broadcastText" placeholder="Broadcast message..."></textarea><div class="broadcast-actions"><button id="broadcastCancel" type="button">Cancel</button><button id="broadcastSend" type="button">Send Broadcast</button></div></div></div>
<div class="announcement-admin-overlay" id="announcementAdminOverlay"><div class="announcement-admin-box"><div class="broadcast-head"><div><b>Announcement</b><div class="broadcast-sub">Official PJMC update</div></div><button id="adminAnnouncementClose" type="button">×</button></div><input id="announcementTitleInput" placeholder="Announcement title"><textarea id="announcementBodyInput" placeholder="Announcement message..."></textarea><div class="announcement-admin-row"><label>Expiry <select id="announcementExpiry"><option value="24">24 hours</option><option value="48" selected>48 hours</option><option value="72">72 hours</option><option value="168">7 days</option></select></label><label><input id="announcementPinned" type="checkbox"> Pin</label></div><div class="broadcast-actions"><button id="announcementCancel" type="button">Cancel</button><button id="announcementSend" type="button">Publish Announcement</button></div><div class="announcement-admin-list" id="announcementAdminList"></div></div></div>
<dialog class="profile-dialog" id="studentDetails" aria-labelledby="detailsHeading"><header><h2 id="detailsHeading">छात्र विवरण</h2><button class="profile-close" id="detailsClose" aria-label="बंद करें" type="button">×</button></header><div id="studentDetailsBody"></div></dialog>
<dialog class="pj-report-dialog" id="adminReportDialog" aria-labelledby="adminReportTitle">
<h2 id="adminReportTitle">चैट रिपोर्ट्स</h2><div class="report-buttons"><select id="adminReportFilter" aria-label="रिपोर्ट की स्थिति"><option value="open">लंबित</option><option value="resolved">हल हुई</option><option value="dismissed">खारिज</option></select><button type="button" id="adminReportRefresh">रीफ़्रेश</button><button type="button" id="adminReportsClose">बंद करें</button></div>
<output id="adminReportNote" aria-live="polite"></output><div id="adminReportRows"></div><button id="adminReportMore" type="button" hidden>पुरानी रिपोर्ट्स देखें</button></dialog>
<div class="overlay" id="overlay"><div class="modal"><h3 id="modalTitle">Request</h3><p id="modalText"></p><div class="modal-actions"><button class="close" id="modalClose" type="button">Close</button><button class="ok" id="modalOk" type="button">OK</button></div></div></div>

<script>
window.PJMC_ADMIN = {
  tokenUrl: <?=json_encode(basename(__FILE__), JSON_UNESCAPED_SLASHES)?> + '?action=token',
  students: <?=json_encode($students, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)?>,
};
</script>

<script type="module">
import {initializeApp} from "https://www.gstatic.com/firebasejs/12.19.0/firebase-app.js";
import {getAuth, signInWithCustomToken} from "https://www.gstatic.com/firebasejs/12.19.0/firebase-auth.js";
import {getFirestore, collection, doc, setDoc, updateDoc, addDoc, getDoc, getDocs, query, where, orderBy, limit, startAfter, endAt, getDocsFromServer, onSnapshot, serverTimestamp, writeBatch, deleteDoc, Timestamp} from "https://www.gstatic.com/firebasejs/12.19.0/firebase-firestore.js";

const firebaseConfig = {
  apiKey: "AIzaSyClvEv5P_Y6G0Ed_OAvEmmp3J4XUzjS3hY",
  authDomain: "pjmc-live-chat.firebaseapp.com",
  projectId: "pjmc-live-chat",
  storageBucket: "pjmc-live-chat.firebasestorage.app",
  messagingSenderId: "546258760061",
  appId: "1:546258760061:web:6e06c823534dde98721c14"
};

const app = initializeApp(firebaseConfig);
const auth = getAuth(app);
const db = getFirestore(app);
const students = Array.isArray(window.PJMC_ADMIN.students) ? window.PJMC_ADMIN.students : [];

const $ = id => document.getElementById(id);
const notifyBtn=$('notifyBtn'), newMessageBar=$('newMessageBar');
const appBox = $('app'), list = $('studentList'), search = $('search'), requestToggle = $('requestToggle'), requestCount = $('requestCount'), requestList = $('requestList'), statusToggle=$('statusToggle'), statusCount=$('statusCount'), statusRequestList=$('statusRequestList');
const welcome = $('welcome'), header = $('header'), havatar = $('havatar'), hname = $('hname'), hsub = $('hsub'), messages = $('messages'), typing = $('typing'), composer = $('composer'), input = $('input'), send = $('send'), back = $('back');
const overlay = $('overlay'), modalTitle = $('modalTitle'), modalText = $('modalText'), modalClose = $('modalClose'), modalOk = $('modalOk');
const messagesMode=$('messagesMode'),studentsMode=$('studentsMode'),studentChatsMode=$('studentChatsMode'),sideTitle=$('sideTitle'),broadcastBtn=$('broadcastBtn'),adminAnnouncementBtn=$('adminAnnouncementBtn'),broadcastOverlay=$('broadcastOverlay'),broadcastClose=$('broadcastClose'),broadcastClass=$('broadcastClass'),broadcastSection=$('broadcastSection'),broadcastSelectAll=$('broadcastSelectAll'),broadcastList=$('broadcastList'),broadcastText=$('broadcastText'),broadcastCancel=$('broadcastCancel'),broadcastSend=$('broadcastSend'),announcementAdminOverlay=$('announcementAdminOverlay'),adminAnnouncementClose=$('adminAnnouncementClose'),announcementTitleInput=$('announcementTitleInput'),announcementBodyInput=$('announcementBodyInput'),announcementExpiry=$('announcementExpiry'),announcementPinned=$('announcementPinned'),announcementCancel=$('announcementCancel'),announcementSend=$('announcementSend'),announcementAdminList=$('announcementAdminList'),headerMenuBtn=$('headerMenuBtn'),chatTabs=$('chatTabs'),messageActions=$('messageActions'),actionReply=$('actionReply'),actionReact=$('actionReact'),actionForward=$('actionForward'),actionDeleteMe=$('actionDeleteMe'),actionDeleteEveryone=$('actionDeleteEveryone'),actionCancel=$('actionCancel'),reactionPicker=$('reactionPicker'),forwardOverlay=$('forwardOverlay'),forwardClose=$('forwardClose'),forwardSearch=$('forwardSearch'),forwardList=$('forwardList'),emojiBtn=$('emojiBtn'),emojiPicker=$('emojiPicker'),micBtn=$('micBtn'),recordingBar=$('recordingBar'),recordingTime=$('recordingTime'),recordingStop=$('recordingStop'),clearActions=$('clearActions'),clearCancel=$('clearCancel'),clearConfirm=$('clearConfirm'),replyBar=$('replyBar'),replyTitle=$('replyTitle'),replyText=$('replyText'),replyCancel=$('replyCancel'),attachBtn=$('attachBtn'),attachmentSheet=$('attachmentSheet'),fileInput=$('fileInput'),cameraInput=$('cameraInput'),filePreview=$('filePreview'),attachmentCancel=$('attachCancel');

let adminUser = null;
let activeStudent = null;
let activeConversationId = null;
let activeConversationType = "studentAdmin";
let openTabs = [];
let activeTabKey = null;
let currentMessageForAction = null;
let replyTarget = null;
let selectedFile=null;
let currentClearAt = 0;
let stopReactions=null,currentMessages=[],reactionData=new Map();
let mediaRecorder=null,recordingStream=null,recordingChunks=[],recordingTimer=null,recordingStartedAt=0;
let cachedForwardDestinations=[];
let pushForegroundReady=false;
const adminAnnouncementData=new Map();
const hiddenMessageKeys=new Set();
let stopRequests = null;
let stopMessages = null;
let stopTyping = null;
let stopTypingPreview = null;
let stopPresence = null;
let adminPresenceRefreshTimer = null;
let adminPresenceSnapshot = null;
const ADMIN_PRESENCE_STALE_MS = 65000;
const ADMIN_PRESENCE_REFRESH_MS = 5000;
let requestDocs = [];
let statusDocs = [];
let stopStatusRequests = null;
const activity = new Map();

const uidFor = id => 'student_' + String(id);
const adminConversationId = uid => 'admin__' + uid;
const pairId = (a,b) => [String(a),String(b)].sort().join('__');

function esc(v){return String(v ?? '').replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;').replaceAll("'",'&#039;');}
function renderLegacyText(v){const raw=String(v??'');let out='',last=0;const rx=/https?:\/\/[^\s<>"']+/gi;let m;while((m=rx.exec(raw))){const clean=m[0].replace(/[),.!?]+$/,'');if(!clean)continue;let domain='';try{domain=new URL(clean).hostname}catch(_){}out+=esc(raw.slice(last,m.index))+`<a href="${esc(clean)}" target="_blank" rel="noopener noreferrer">${esc(clean)}</a><div style="font-size:10px;color:#48617f">🔗 ${esc(domain)}</div>`;last=m.index+clean.length;}return out+esc(raw.slice(last));}
async function renderLegacyPinnedBar(cid=activeConversationId){let bar=document.getElementById('pjmcLegacyPinnedBar');if(!bar&&messages?.parentNode){bar=document.createElement('div');bar.id='pjmcLegacyPinnedBar';bar.style.cssText='display:none;padding:8px 12px;background:#fff4d6;border-bottom:1px solid #ead7a3;color:#213650;font-size:12px;cursor:pointer;max-height:60px;overflow:hidden';messages.parentNode.insertBefore(bar,messages);}if(!bar)return;if(!cid){bar.style.display='none';return;}try{const pinId=('pins_'+adminUser.uid+'_'+cid).replace(/[^A-Za-z0-9_-]/g,'_');const snap=await getDoc(doc(db,'pjmc_chat_pins',pinId));if(cid!==activeConversationId)return;const pins=snap.exists()&&Array.isArray(snap.data().pins)?snap.data().pins:[];if(!pins.length){bar.style.display='none';return;}bar.style.display='block';bar.textContent='📌 '+pins.map(x=>x.text||'Pinned message').join(' · ');bar.onclick=()=>{const item=pins.find(x=>x.id);const node=item&&document.getElementById('legacy-msg-'+item.id);node?.scrollIntoView({behavior:'smooth',block:'center'});};}catch(_){if(cid===activeConversationId)bar.style.display='none';}}
async function legacyToggleStar(){const m=currentMessageForAction;if(!m||!activeConversationId||!adminUser)return;const key=('legacy_'+adminUser.uid+'_'+activeConversationId+'_'+m.id).replace(/[^A-Za-z0-9_-]/g,'_');const ref=doc(db,'pjmc_starred',key);try{const snap=await getDoc(ref);if(snap.exists())await deleteDoc(ref);else await setDoc(ref,{uid:adminUser.uid,scope:'legacy',cid:activeConversationId,messageId:m.id,text:String(m.text||m.fileName||'').slice(0,4000),senderName:m.senderName||'',createdAt:serverTimestamp(),originalCreatedAt:m.createdAt||null});messageActions.style.display='none';showModal('Starred',snap.exists()?'Starred से हटाया गया।':'Message starred हो गया।');}catch(e){showModal('Star failed',e.message);}}
async function legacyTogglePin(){const m=currentMessageForAction,cid=activeConversationId;if(!m||!activeConversationId)return;try{const pinId=('pins_'+adminUser.uid+'_'+cid).replace(/[^A-Za-z0-9_-]/g,'_'),ref=doc(db,'pjmc_chat_pins',pinId),snap=await getDoc(ref);const arr=snap.exists()&&Array.isArray(snap.data().pins)?snap.data().pins:[];let next;if(arr.some(x=>x.id===m.id))next=arr.filter(x=>x.id!==m.id);else{if(arr.length>=3)throw new Error('एक chat में अधिकतम 3 messages pin कर सकते हैं।');next=[...arr,{id:m.id,text:String(m.text||m.fileName||'Message').slice(0,250),senderName:m.senderName||'',createdAtMs:m.createdAt?.toMillis?.()||Date.now()}];}await setDoc(ref,{uid:adminUser.uid,cid,pins:next,updatedAt:serverTimestamp()},{merge:true});messageActions.style.display='none';if(activeConversationId!==cid)return;await renderLegacyPinnedBar(cid);showModal('Pinned',next.some(x=>x.id===m.id)?'Message pin हो गया।':'Pin हटा दिया गया।');}catch(e){showModal('Pin failed',e.message);}}
async function legacyEditMessage(){const m=currentMessageForAction;if(!m||!adminUser||m.senderUid!==adminUser.uid){showModal('Edit message','आप केवल अपना message edit कर सकते हैं।');return;}const created=m.createdAt?.toMillis?.()||0;if(!created||Date.now()-created>15*60*1000){showModal('Edit message','Message केवल भेजने के 15 मिनट के अंदर edit हो सकता है।');return;}if(m.deletedForEveryone){showModal('Edit message','Deleted message edit नहीं हो सकता।');return;}const value=prompt('Message edit करें',m.text||'');if(value===null)return;const text=value.trim();if(!text){showModal('Edit message','खाली message save नहीं किया जा सकता।');return;}try{await updateDoc(doc(db,'conversations',activeConversationId,'messages',m.id),{text:text.slice(0,4000),edited:true,editedAt:serverTimestamp()});messageActions.style.display='none';showModal('Message updated','Message edit हो गया।');}catch(e){showModal('Edit failed',e.message);}}

function formatTime(ts){return ts?.toDate ? ts.toDate().toLocaleTimeString('en-IN',{hour:'2-digit',minute:'2-digit'}) : ''}
function formatDate(ts){return ts?.toDate ? ts.toDate().toLocaleDateString('en-IN',{day:'2-digit',month:'short',year:'numeric'}) : ''}
function studentByUid(uid){return students.find(s => uidFor(s.id) === uid) || null;}


function updateNotifyToggle(){if(notifyBtn)notifyBtn.setAttribute('aria-pressed',String(notificationsEnabled));}
async function enableNotifications(){
 if(!('Notification' in window)){showModal('Notifications','इस browser में notifications उपलब्ध नहीं हैं।');return false;}
 let p=Notification.permission;if(p==='denied'){showModal('Notifications','Browser settings में notifications Allow करें।');return false;}
 if(p!=='granted')p=await Notification.requestPermission();
 notificationsEnabled=p==='granted';localStorage.setItem('pjmc_admin_notifications',notificationsEnabled?'1':'0');updateNotifyToggle();if(notificationsEnabled)showModal('Notifications','Admin notifications ON हैं।');return notificationsEnabled;
}
function notifyIncoming(title,body,cid){
 if(!notificationsEnabled||!('Notification' in window)||Notification.permission!=='granted')return;
 try{new Notification(title,{body,tag:'pjmc-admin-'+cid});}catch(_){}
 try{const C=window.AudioContext||window.webkitAudioContext;if(C){const c=new C(),o=c.createOscillator(),g=c.createGain();o.frequency.value=880;g.gain.value=.035;o.connect(g);g.connect(c.destination);o.start();o.stop(c.currentTime+.08);}}catch(_){}
}

async function sendPush(targets,title,body,cid,type='message',extra={}){
 try{
  const payload={
   title:String(title||'PJMC Messages'),
   body:String(body||'New message'),
   cid:String(cid||''),
   type:String(type||'message'),
   ...extra
  };
  if(Array.isArray(targets)) payload.targets=targets;
  const r=await fetch('?action=push',{
   method:'POST',
   credentials:'same-origin',
   headers:{'Content-Type':'application/json'},
   body:JSON.stringify(payload)
  });
  const raw=await r.text();
  let data;
  try{data=JSON.parse(raw)}catch{throw new Error('FCM notify response invalid: '+raw.substring(0,220));}
  if(!data.success){
   console.warn('FCM notify failed:',data.message||'Unknown error',data);
   return data;
  }
  return data;
 }catch(e){
  console.warn('Push send failed:',e);
  return {success:false,message:e.message||'Push send failed'};
 }
}

function deviceId(){let k='pjmc_fcm_admin_device_id';let v=localStorage.getItem(k);if(!v){v=crypto?.randomUUID?crypto.randomUUID():('a_'+Date.now()+'_'+Math.random().toString(36).slice(2));localStorage.setItem(k,v);}return v;}
function showRealPushStatus(ok){showModal('Notifications',ok?'Real FCM notifications ON हैं।':'Browser notification ON है, लेकिन FCM setup पूरा नहीं हुआ।');}
function showNewMessages(n=1){newMessageCount=Math.min(99,newMessageCount+n);if(newMessageBar){newMessageBar.textContent=`↓ ${newMessageCount} new message${newMessageCount>1?'s':''}`;newMessageBar.style.display='block';}}
function hideNewMessages(){newMessageCount=0;if(newMessageBar)newMessageBar.style.display='none';}
function isAtBottom(){return messages.scrollHeight-messages.scrollTop-messages.clientHeight<60;}
function handleAdminActivityUpdate(cid,d){
 if(!d?.updatedAt)return;
 const sig=`${d.updatedAt?.toMillis?.()||0}|${d.lastSenderUid||''}|${d.lastMessage||''}`;const old=adminSeenSignatures.get(cid);adminSeenSignatures.set(cid,sig);
 const incoming=d.lastSenderUid&&d.lastSenderUid!==adminUser?.uid;if(old!==undefined&&old!==sig&&incoming){
  const active=activeConversationId===cid&&document.visibilityState==='visible';
  if((!active||!isAtBottom())&&!pushForegroundReady)notifyIncoming(d.lastSenderName||'Student',d.lastMessage||'New message',cid);
 }
}
async function firebaseLogin(){
  const r = await fetch(window.PJMC_ADMIN.tokenUrl,{method:'GET',credentials:'same-origin',cache:'no-store'});
  const raw = await r.text();
  let data;
  try{data=JSON.parse(raw);}catch(e){throw new Error('Admin token endpoint ने valid JSON नहीं दिया: '+raw.substring(0,300));}
  if(!data.success || !data.token) throw new Error(data.message || 'Admin Firebase login failed');
  const c = await signInWithCustomToken(auth,data.token);
  adminUser = c.user;
}

const actionStar=$('actionStar'),actionPin=$('actionPin'),actionEdit=$('actionEdit');
const approvedPairs=new Map();
let notificationsEnabled=localStorage.getItem('pjmc_admin_notifications')==='1';
const adminSeenSignatures=new Map();
let newMessageCount=0;
const conversationActivity=new Map();
function convLabel(item){return item.type==='pair'?`${item.s1?.student_name||'Student'} ↔ ${item.s2?.student_name||'Student'}`:(item.student?.student_name||'Student');}
function renderStudents(){
  const term=search.value.trim().toLowerCase();
  list.innerHTML='';
  if(messagesMode.classList.contains('active')){
    sideTitle.textContent='हाल की बातचीत';
    const items=[...conversationActivity.values()].filter(x=>x.hasActivity&&(!term||convLabel(x).toLowerCase().includes(term)||(x.lastMessage||'').toLowerCase().includes(term)));
    items.sort((a,b)=>(b.updatedAt?.toMillis?.()||0)-(a.updatedAt?.toMillis?.()||0));
    if(!items.length){list.innerHTML='<div class="empty">अभी कोई message/chat नहीं है।</div>';return;}
    for(const item of items){
      const label=convLabel(item),last=item.lastMessage||'No messages yet';
      const row=document.createElement('div');row.className='row'+(item.key===activeConversationId?' active':'')+(item.type==='pair'?' pair':'');
      const avatar=item.type==='pair'?(item.s1?.photo_url||item.s2?.photo_url):item.student?.photo_url;
      row.innerHTML=`<img class="avatar" src="${esc(avatar||'../assets/images/default-usermsg.png')}" alt=""><div class="info"><div class="top"><div class="name">${esc(label)}</div><div class="time">${esc(formatTime(item.updatedAt))}</div></div><div class="preview">${esc(last)}</div><div class="meta-line">${item.type==='pair'?'<span class="pair-tag">APPROVED CHAT</span>':'Admin Chat'}</div></div>${item.unread?'<div class="badge unread-dot" aria-label="अपठित" title="अपठित"></div>':''}`;
      row.tabIndex=0;row.setAttribute('role','button');row.onkeydown=e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();row.click();}};row.onclick=()=>openConversationItem(item);list.appendChild(row);
    }
  }else if(studentsMode.classList.contains('active')){
    sideTitle.textContent='छात्रों की सूची';
    const arr=students.filter(s=>[s.student_name,s.father_name,s.admission_no,s.mobile,s.class,s.section].join(' ').toLowerCase().includes(term));
    arr.sort((a,b)=>String(a.student_name||'').localeCompare(String(b.student_name||'')));
    if(!arr.length){list.innerHTML='<div class="empty">कोई student नहीं मिला।</div>';return;}
    for(const s of arr){
      const row=document.createElement('div');row.className='row';
      row.innerHTML=`<img class="avatar" src="${esc(s.photo_url||'../assets/images/default-usermsg.png')}" alt=""><div class="info"><div class="top"><div class="name">${esc(s.student_name||'Student')}</div></div><div class="preview">Admission: ${esc(s.admission_no||'-')}</div><div class="meta-line">${s.class?'Class '+esc(s.class):''}</div></div>`;
      row.tabIndex=0;row.setAttribute('role','button');row.onkeydown=e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();row.click();}};row.onclick=()=>openStudent(s);list.appendChild(row);
    }
  }else{
    sideTitle.textContent='स्वीकृत छात्र चैट';
    const pairs=[...approvedPairs.values()].map(p=>{
      const s1=studentByUid(p.studentA),s2=studentByUid(p.studentB),d=allConversationDocs.get(p.id)||{};
      return s1&&s2?{...d,key:p.id,type:'pair',s1,s2,hasActivity:true,lastMessage:d.lastMessage||'No messages yet'}:null;
    }).filter(Boolean).filter(x=>!term||convLabel(x).toLowerCase().includes(term)||(x.lastMessage||'').toLowerCase().includes(term));
    pairs.sort((a,b)=>(b.updatedAt?.toMillis?.()||0)-(a.updatedAt?.toMillis?.()||0));
    if(!pairs.length){list.innerHTML='<div class="empty">अभी कोई approved student chat नहीं है।</div>';return;}
    for(const item of pairs){
      const row=document.createElement('div');row.className='row pair'+(item.key===activeConversationId?' active':'');
      const avatar=item.s1.photo_url||item.s2.photo_url;
      row.innerHTML=`<img class="avatar" src="${esc(avatar||'../assets/images/default-usermsg.png')}" alt=""><div class="info"><div class="top"><div class="name">${esc(convLabel(item))}</div><div class="time">${esc(formatTime(item.updatedAt))}</div></div><div class="preview">${esc(item.lastMessage||'No messages yet')}</div><div class="meta-line"><span class="pair-tag">APPROVED • PRIVATE CHAT</span></div></div>`;
      row.tabIndex=0;row.setAttribute('role','button');row.onkeydown=e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();row.click();}};row.onclick=()=>openConversationItem(item);list.appendChild(row);
    }
  }
}
function openConversationItem(item){
  openConversation(item,item.key,item.type==='pair'?convLabel(item):'Admin • Realtime');
}

let stopAllConversations = null;
let allConversationDocs = new Map();

function rebuildConversationActivity(){
  conversationActivity.clear();

  for(const [cid,d] of allConversationDocs){
    /* Student -> Admin conversation */
    if(cid.startsWith('admin__')){
      const uid = cid.substring(7);
      const student = studentByUid(uid);
      if(!student) continue;

      const updatedMs = d.updatedAt?.toMillis?.() || 0;
      const hasActivity = !!d.lastMessage || updatedMs > 0;
      if(!hasActivity) continue;

      conversationActivity.set(cid,{
        ...d,
        key:cid,
        type:'studentAdmin',
        student,
        hasActivity:true,
        unread:
          d.lastSenderUid &&
          d.lastSenderUid !== adminUser?.uid &&
          updatedMs > (d.lastSeenByAdminAt?.toMillis?.() || 0)
      });
      continue;
    }

    /* Approved Student <-> Student conversation */
    const pair = approvedPairs.get(cid);
    if(pair){
      const s1 = studentByUid(pair.studentA);
      const s2 = studentByUid(pair.studentB);
      if(!s1 || !s2) continue;

      const updatedMs = d.updatedAt?.toMillis?.() || 0;
      const hasActivity = !!d.lastMessage || updatedMs > 0;
      if(!hasActivity) continue;

      conversationActivity.set(cid,{
        ...d,
        key:cid,
        type:'pair',
        s1,
        s2,
        hasActivity:true,
        unread:
          d.lastSenderUid &&
          d.lastSenderUid !== adminUser?.uid &&
          updatedMs > (d.lastSeenByAdminAt?.toMillis?.() || 0)
      });
    }
  }

  renderStudents();
}

let initialPair=new URLSearchParams(location.search).get('cid')||'';
function startActivityListeners(){
  stopAllConversations?.();

  /*
     Admin already has permission to read all conversations.
     A single realtime listener is more reliable than creating
     hundreds of individual listeners for every student.
  */
  stopAllConversations = onSnapshot(
    collection(db,'conversations'),
    snap => {
      allConversationDocs = new Map();
      snap.forEach(d=>allConversationDocs.set(d.id,d.data()));
      rebuildConversationActivity();
      snap.docChanges().forEach(ch=>{
        if(ch.type==='added' && !adminSeenSignatures.has(ch.doc.id)){
          const d=ch.doc.data();adminSeenSignatures.set(ch.doc.id,`${d.updatedAt?.toMillis?.()||0}|${d.lastSenderUid||''}|${d.lastMessage||''}`);
        }else if(ch.type!=='added'){handleAdminActivityUpdate(ch.doc.id,ch.doc.data());}
      });
    },
    e => {
      console.error('Admin conversation list failed:',e);
      list.innerHTML =
        '<div class="empty error">Messages load नहीं हुए<br><br>'+
        esc(e.message||'Permission error')+
        '</div>';
    }
  );

  /*
     Keep approved pairs realtime. We only rebuild the already-loaded
     conversations when approval data changes.
  */
  onSnapshot(
    collection(db,'approvals'),
    snap => {
      approvedPairs.clear();
      snap.forEach(d=>{
        const v=d.data()||{};
        if(v.status==='approved'){
          approvedPairs.set(d.id,{id:d.id,...v});
        }
      });
      rebuildConversationActivity();
      if(thread?.item.type==='pair'&&!approvedPairs.has(thread.cid))back.click();
      if(initialPair&&!thread&&approvedPairs.has(initialPair)){
       const approval=approvedPairs.get(initialPair),s1=studentByUid(approval.studentA),s2=studentByUid(approval.studentB);
       if(s1&&s2)openConversation({type:'pair',s1,s2},initialPair);
       initialPair='';
      }
    },
    e => {
      console.error('Approval list failed:',e);
    }
  );
}

const reportsPanel=$('adminReportDialog'),reportList=$('adminReportRows'),reportFilter=$('adminReportFilter');
const reportReasons={abuse:'गाली या बदसलूकी',media:'अनुचित फोटो / वीडियो',spam:'स्पैम या भ्रामक लिंक',threat:'धमकी या परेशान करना',other:'अन्य कारण'};
let reportPageGeneration=0,nextReportId=0,canLoadMore=false,loadingReports=false,countPending=false;
async function reportsAPI(data){
 const r=await fetch('?action=message_reports',{method:'POST',credentials:'same-origin',cache:'no-store',
   headers:{'Content-Type':'application/json','X-PJMC-Report':$('adminReportToken').content},body:JSON.stringify(data)});
 const json=await r.json().catch(()=>({error:'एडमिन पेज फिर से खोलें।'}));
 if(!r.ok||json.error)throw new Error(json.error||'रिपोर्ट सूची लोड नहीं हुई।');return json;
}
function reportText(tag,text){
 const node=document.createElement(tag);node.textContent=String(text||'');return node;
}
function reportTime(value){
 const d=new Date(String(value||'').replace(' ','T')+'Z');
 return Number.isFinite(d.getTime())?d.toLocaleString('hi-IN',{day:'numeric',month:'short',hour:'2-digit',minute:'2-digit'}):'';
}
function localEvidenceURL(raw){
 if(!raw)return '';
 try{const url=new URL(raw,location.href);
   return url.origin===location.origin && ['https:','http:'].includes(url.protocol) && url.pathname.startsWith('/uploads/messages/')?url.href:'';
 }catch(_){return '';}
}
function reportCard(row){
 const card=document.createElement('article'),sender=studentByUid(row.sender_uid)?.student_name ||
   (String(row.sender_uid).startsWith('student_')?row.sender_uid:'PJMC एडमिन');
 card.className='report-card';
 card.append(reportText('h3',reportReasons[row.category]||'शिकायत'),reportText('small',reportTime(row.created_at)));
 card.append(reportText('p','रिपोर्ट करने वाला · '+(row.reporter||'छात्र '+row.reporter_id)+
   [row.reporter_class,row.admission_no].filter(Boolean).map(v=>' · '+v).join('')));
 card.append(reportText('p','मैसेज भेजने वाला · '+sender));
 card.append(reportText('blockquote',row.message_text||row.media_name||'मीडिया मैसेज'));
 if(row.note)card.append(reportText('p','छात्र की टिप्पणी · '+row.note));
 const url=localEvidenceURL(row.media_url);
 if(url){const link=reportText('a',row.media_name||'अटैचमेंट देखें');link.href=url;link.rel='noopener noreferrer';link.target='_blank';card.append(link);}
 if(row.reviewed_at)card.append(reportText('small','पिछली समीक्षा · '+reportTime(row.reviewed_at)));
 const actions=document.createElement('div');actions.className='report-buttons';
 const options=row.report_state==='open'?[['resolved','हल हुई'],['dismissed','खारिज करें']]:[['open','दोबारा खोलें']];
 for(const [to,label] of options){
   const b=reportText('button',label);b.type='button';actions.append(b);
   b.onclick=async()=>{
     const gen=reportPageGeneration;for(const x of actions.children)x.disabled=true;
     try{await reportsAPI({op:'update',id:row.id,from:row.report_state,to});if(reportsPanel.open && gen===reportPageGeneration)await loadReportPage();}
     catch(e){if(gen===reportPageGeneration)$('adminReportNote').textContent=e.message;}
     finally{for(const x of actions.children)x.disabled=false;}
   };
 }
 if(row.conversation_id&&row.message_id){
  const original=reportText('button','मूल मैसेज देखें'),detail=reportText('p','');original.type='button';
  original.onclick=async()=>{original.disabled=true;
   try{const snap=await getDoc(doc(db,'conversations',row.conversation_id,'messages',row.message_id));
    const m=snap.exists()?snap.data():null;
    detail.textContent=!m?'मूल मैसेज अब उपलब्ध नहीं है।':(m.deletedForEveryone?'हटाया गया मैसेज · ':'')+(m.text||m.fileName||'मीडिया मैसेज');
   }catch{detail.textContent='मूल मैसेज लोड नहीं हुआ।';}finally{original.disabled=false;}
  };
  card.append(original,detail);
 }
 card.append(actions);return card;
}
async function loadReportPage(more=false){
 if(more && (loadingReports||!canLoadMore))return;
 const gen=++reportPageGeneration,state=reportFilter.value;
 loadingReports=true;$('adminReportMore').disabled=true;
 if(!more){nextReportId=0;canLoadMore=false;reportList.replaceChildren();$('adminReportMore').hidden=true;}
 $('adminReportNote').textContent='लोड हो रहा है…';
 try{
   const data=await reportsAPI({op:'list',state,before:more?nextReportId:0});
   if(gen!==reportPageGeneration||!reportsPanel.open)return;
   $('adminReportCount').textContent=String(data.count);for(const row of data.rows)reportList.append(reportCard(row));
   nextReportId=data.rows.at(-1)?.id||0;canLoadMore=!!data.more;
   $('adminReportMore').hidden=!canLoadMore;$('adminReportNote').textContent=reportList.children.length?'':'इस सूची में कोई रिपोर्ट नहीं है।';
 }catch(e){if(gen===reportPageGeneration)$('adminReportNote').textContent=e.message;}
 finally{if(gen===reportPageGeneration){loadingReports=false;$('adminReportMore').disabled=false;}}
}
async function refreshReportCount(){
 if(countPending || document.hidden || reportsPanel.open)return;
 const gen=reportPageGeneration;countPending=true;
 try{const d=await reportsAPI({op:'count'});if(gen===reportPageGeneration)$('adminReportCount').textContent=String(d.count);}
 catch(_){if(gen===reportPageGeneration)$('adminReportCount').textContent='—';}finally{countPending=false;}
}
$('adminReportsOpen').onclick=()=>{reportFilter.value='open';reportsPanel.showModal();loadReportPage();};
$('adminReportsClose').onclick=()=>reportsPanel.close();
reportsPanel.addEventListener('close',()=>{++reportPageGeneration;loadingReports=false;refreshReportCount();});
$('adminReportRefresh').onclick=()=>loadReportPage();$('adminReportMore').onclick=()=>loadReportPage(true);reportFilter.onchange=()=>loadReportPage();
refreshReportCount();setInterval(refreshReportCount,60000);document.addEventListener('visibilitychange',refreshReportCount);

function renderRequests(){
  const pending=requestDocs.filter(r=>r.status==='pending');
  requestCount.textContent=String(pending.length);
  requestList.innerHTML='';
  if(!requestDocs.length){requestList.innerHTML='<div class="empty">अभी कोई chat request नहीं है।</div>';return;}
  const sorted=[...requestDocs].sort((a,b)=>Number(b.status==='pending')-Number(a.status==='pending')||(b.requestedAt?.toMillis?.()||0)-(a.requestedAt?.toMillis?.()||0));
  for(const r of sorted){
    const card=document.createElement('div'); card.className='request-card';
    const status=r.status||'pending';
    card.innerHTML=`<div class="request-title">${esc(r.fromName||'Student')} → ${esc(r.toName||'Student')}</div><div class="request-desc">इन दोनों students के बीच direct chat के लिए request.</div><span class="status ${esc(status)}">${esc(status.toUpperCase())}</span>${status==='pending'?'<div class="request-actions"><button class="approve" data-action="approve">Approve</button><button class="reject" data-action="reject">Reject</button></div>':''}`;
    card.querySelector('[data-action="approve"]')?.addEventListener('click',()=>handleApproval(r,true));
    card.querySelector('[data-action="reject"]')?.addEventListener('click',()=>handleApproval(r,false));
    if(status==='approved'){
     const revoke=reportText('button','मंज़ूरी वापस लें');revoke.type='button';revoke.className='reject';
     const actions=document.createElement('div');actions.className='request-actions';actions.append(revoke);card.append(actions);
     revoke.onclick=()=>confirmAction('चैट की मंज़ूरी वापस लें?',(r.fromName||'छात्र')+' और '+(r.toName||'छात्र')+' की चैट का अनुरोध अस्वीकृत दर्ज होगा।','मंज़ूरी वापस लें',()=>handleApproval(r,false));
    }
    requestList.appendChild(card);
  }
}

async function handleApproval(r,approve){
  try{
    const cid=r.conversationId || pairId(r.fromUid,r.toUid);
    const approvalRef=doc(db,'approvals',cid);
    const requestRef=doc(db,'chat_requests',r.id||cid);
    const batch=writeBatch(db);
    batch.set(approvalRef,{
      conversationId:cid,
      studentA:r.fromUid,
      studentB:r.toUid,
      status:approve?'approved':'rejected',
      requestedBy:r.fromUid,
      requestedAt:r.requestedAt || serverTimestamp(),
      ...(approve ? {approvedBy:adminUser.uid, approvedAt:serverTimestamp()} : {rejectedBy:adminUser.uid, rejectedAt:serverTimestamp()})
    },{merge:true});
    batch.set(requestRef,{
      conversationId:cid,
      fromUid:r.fromUid,
      fromStudentId:String(r.fromStudentId||''),
      fromName:r.fromName||'Student',
      toUid:r.toUid,
      toStudentId:String(r.toStudentId||''),
      toName:r.toName||'Student',
      status:approve?'approved':'rejected',
      ...(approve ? {approvedBy:adminUser.uid, approvedAt:serverTimestamp()} : {rejectedBy:adminUser.uid, rejectedAt:serverTimestamp()})
    },{merge:true});
    await batch.commit();
    showModal(approve?'Request Approved':'Request Rejected',approve?'अब दोनों students आपस में realtime chat कर सकते हैं।':'Request reject कर दी गई है।');
  }catch(e){showModal('Action Failed',e.message||'Unable to update request.');}
}

function startRequestListener(){
  stopRequests?.();
  stopRequests=onSnapshot(collection(db,'chat_requests'),snap=>{
    requestDocs=[]; snap.forEach(d=>requestDocs.push({id:d.id,...d.data()})); renderRequests();
  },e=>{requestList.innerHTML='<div class="empty error">Request load error<br><br>'+esc(e.message)+'</div>';});
}


function renderStatusRequests(){
 const pending=statusDocs.filter(s=>s.status==='pending'&&!(s.expiresAt?.toMillis?.()<=Date.now())); statusCount.textContent=String(pending.length); statusRequestList.innerHTML='';
 if(!statusDocs.length){statusRequestList.innerHTML='<div class="empty">अभी कोई status नहीं है।</div>';return;}
 const sorted=[...statusDocs].sort((a,b)=>Number(b.status==='pending')-Number(a.status==='pending')||(b.createdAt?.toMillis?.()||0)-(a.createdAt?.toMillis?.()||0));
 for(const s of sorted){
   const card=document.createElement('div');card.className='request-card';
   let preview=''; if(s.type==='text'){preview=`<div class="request-desc">${esc(s.text||'')}</div>`;} else if(s.mediaUrl){preview=s.type==='video'?`<video src="${esc(s.mediaUrl)}" preload="none" playsinline controls style="width:100%;max-height:180px;border-radius:10px;margin-top:8px;background:#111"></video>`:`<img src="${esc(s.mediaUrl)}" loading="lazy" alt="स्टेटस फोटो" style="width:100%;max-height:180px;object-fit:contain;border-radius:10px;margin-top:8px;background:#111">`;}
   const status=s.status||'pending';
   let actions='';
   if(status==='pending') actions='<div class="request-actions"><button class="approve" data-action="approve">Approve</button><button class="reject" data-action="reject">Reject</button></div>';
   else if(status==='approved') actions='<div class="request-actions"><button class="approve" data-action="publish">Publish</button></div>';
   card.innerHTML=`<div class="request-title">${esc(s.ownerName||'Student')} • ${esc(s.type||'status')}</div><div class="request-desc">24 घंटे का status • ${esc(formatTime(s.createdAt))}</div>${preview}<span class="status ${esc(status)}">${esc(status.toUpperCase())}</span>${actions}`;
   card.querySelector('[data-action="approve"]')?.addEventListener('click',()=>handleStatusApproval(s,true));
   card.querySelector('[data-action="publish"]')?.addEventListener('click',()=>handleStatusApproval(s,true));
   card.querySelector('[data-action="reject"]')?.addEventListener('click',()=>handleStatusApproval(s,false));
   if(s.caption)card.insertBefore(reportText('p',s.caption),card.querySelector('.status'));
   if(status==='approved'){
    const withdraw=reportText('button','प्रकाशित स्टेटस हटाएँ');withdraw.type='button';withdraw.className='reject';
    card.querySelector('.request-actions').append(withdraw);
    withdraw.onclick=()=>confirmAction('स्टेटस हटाएँ?',(s.ownerName||'छात्र')+' का यह स्टेटस छात्रों की सूची से हट जाएगा।','स्टेटस हटाएँ',()=>handleStatusApproval(s,false));
   }
   if(s.expiresAt?.toMillis?.()<=Date.now()){
    for(const button of card.querySelectorAll('[data-action="approve"],[data-action="publish"]'))button.disabled=true;
    card.append(reportText('small','स्टेटस की अवधि समाप्त'));
   }
   statusRequestList.appendChild(card);
 }
}
async function handleStatusApproval(s,approve){
 try{
   const statusRef=doc(db,'statuses',s.id);
   const publicRef=doc(db,'status_public',s.id);
   const batch=writeBatch(db);
   if(approve){
     if(s.expiresAt?.toMillis?.()<=Date.now())throw new Error('स्टेटस की अवधि समाप्त हो चुकी है।');
     batch.update(statusRef,{status:'approved',approvedBy:adminUser.uid,approvedAt:serverTimestamp()});
     batch.set(publicRef,{
       statusId:s.id,
       status:'approved',
       ownerUid:s.ownerUid,
       ownerStudentId:String(s.ownerStudentId||''),
       ownerName:s.ownerName||'Student',
       ownerPhotoUrl:s.ownerPhotoUrl||'../assets/images/default-usermsg.png',
       type:s.type||'text',
       text:s.text||'',
       caption:s.caption||'',
       mediaUrl:s.mediaUrl||'',
       mediaPath:s.mediaPath||'',
       createdAt:s.createdAt||serverTimestamp(),
       expiresAt:s.expiresAt||Timestamp.fromMillis((s.createdAt?.toMillis?.()||Date.now())+86400000),
       approvedAt:serverTimestamp()
     },{merge:true});
   }else{
     batch.update(statusRef,{status:'rejected',rejectedBy:adminUser.uid,rejectedAt:serverTimestamp()});
     batch.delete(publicRef);
   }
   await batch.commit();
   showModal(approve?'Status Approved':'Status Rejected',approve?'अब यह status सभी students को दिखाई देगा।':'Status reject कर दिया गया है।');
 }catch(e){showModal('Action Failed',e.message||'Status update failed.');}
}
function startStatusRequestListener(){
 stopStatusRequests?.();
 const q=collection(db,'statuses');
 stopStatusRequests=onSnapshot(q,snap=>{statusDocs=[];snap.forEach(d=>statusDocs.push({id:d.id,...d.data()}));renderStatusRequests();},e=>{statusRequestList.innerHTML='<div class="empty error">Status load error<br><br>'+esc(e.message)+'</div>';});
}

function formatAdminPresence(snap){
 if(!snap || !snap.exists())return 'Last seen unavailable';

 const d=snap.data()||{};
 const lastActiveMs=d.lastActive?.toMillis?.()||0;

 /*
  * केवल online=true पर भरोसा नहीं करना है।
  * Student का heartbeat stale हो जाने पर उसे online नहीं दिखाना है।
  */
 const fresh=!!lastActiveMs &&
   (Date.now()-lastActiveMs)<=ADMIN_PRESENCE_STALE_MS;

 if(d.online===true && fresh){
  return 'online';
 }

 /*
  * Proper pagehide/close में lastSeen मिलेगा।
  * अगर अचानक browser बंद हुआ और lastSeen नहीं आया,
  * तो lastActive को fallback last seen माना जाएगा।
  */
 const ts=d.lastSeen||d.lastActive;

 if(ts?.toDate){
  return 'last seen '+ts.toDate().toLocaleString('en-IN',{
   day:'2-digit',
   month:'short',
   hour:'2-digit',
   minute:'2-digit'
  });
 }

 return 'offline';
}

/*
 * Firestore snapshot तभी बदलता है जब document में नया write हो।
 * इसलिए केवल onSnapshot पर निर्भर रहने से अचानक बंद हुए
 * student का "online" label हमेशा के लिए अटका रह सकता है।
 *
 * यह timer उसी पुराने snapshot को हर कुछ सेकंड में दोबारा
 * evaluate करता है ताकि stale होने के बाद UI अपने आप
 * "last seen ..." दिखा दे।
 */
function refreshAdminPresenceLabel(){
 if(!activeStudent || activeConversationType!=='studentAdmin') return;
 if(adminPresenceSnapshot){
  hsub.textContent=formatAdminPresence(adminPresenceSnapshot);
 }
}

function startAdminPresence(studentId){
 stopAdminPresence();

 adminPresenceSnapshot=null;
 hsub.textContent='Loading...';

 if(!studentId || !adminUser){
  hsub.textContent='Last seen unavailable';
  return;
 }

 const uid=uidFor(studentId);

 stopPresence=onSnapshot(
  doc(db,'presence',uid),
  snap=>{
   if(activeStudent?.id!==studentId)return;
   adminPresenceSnapshot=snap;
   refreshAdminPresenceLabel();
  },
  ()=>{
   if(activeStudent?.id!==studentId)return;
   adminPresenceSnapshot=null;
   hsub.textContent='Last seen unavailable';
  }
 );

 adminPresenceRefreshTimer=setInterval(
  refreshAdminPresenceLabel,
  ADMIN_PRESENCE_REFRESH_MS
 );
}

function stopAdminPresence(){
 stopPresence?.();
 stopPresence=null;

 if(adminPresenceRefreshTimer){
  clearInterval(adminPresenceRefreshTimer);
  adminPresenceRefreshTimer=null;
 }

 adminPresenceSnapshot=null;
}
function populateBroadcastFilters(){
 const classes=[...new Set(students.map(s=>String(s.class||'').trim()).filter(Boolean))].sort((a,b)=>a.localeCompare(b));
 const sections=[...new Set(students.map(s=>String(s.section||'').trim()).filter(Boolean))].sort((a,b)=>a.localeCompare(b));
 broadcastClass.innerHTML='<option value="">All Classes</option>'+classes.map(v=>`<option value="${esc(v)}">Class ${esc(v)}</option>`).join('');
 broadcastSection.innerHTML='<option value="">All Sections</option>'+sections.map(v=>`<option value="${esc(v)}">Section ${esc(v)}</option>`).join('');
}
function renderBroadcastList(){
 const c=broadcastClass.value,s=broadcastSection.value;const arr=students.filter(x=>(!c||String(x.class||'')===c)&&(!s||String(x.section||'')===s));
 broadcastList.innerHTML=arr.length?arr.map(st=>`<label class="broadcast-item"><input type="checkbox" data-student-id="${esc(st.id)}"><img src="${esc(st.photo_url||'../assets/images/default-usermsg.png')}" alt=""><div class="bi-main"><div class="bi-name">${esc(st.student_name||'Student')}</div><div class="bi-sub">Admission: ${esc(st.admission_no||'-')} ${st.class?'• Class '+esc(st.class):''} ${st.section?'• '+esc(st.section):''}</div></div></label>`).join(''):'<div class="empty">कोई student नहीं मिला।</div>';
}
async function sendBroadcast(){
 const ids=[...broadcastList.querySelectorAll('input[data-student-id]:checked')].map(x=>String(x.dataset.studentId));
 const msg=broadcastText.value.trim();if(!ids.length){showModal('Broadcast','कम से कम एक student चुनें।');return;}if(!msg){showModal('Broadcast','Message लिखें।');return;}
 broadcastSend.disabled=true;broadcastSend.textContent='Sending…';
 try{
  const bid=doc(collection(db,'broadcasts')).id;
  const createdAt=serverTimestamp();
  for(let start=0;start<ids.length;start+=200){
   const batch=writeBatch(db);
   for(const sid of ids.slice(start,start+200)){const uid=uidFor(sid),cid=adminConversationId(uid),mref=doc(collection(db,'conversations',cid,'messages'));batch.set(mref,{text:msg,type:'text',senderUid:adminUser.uid,senderName:'PJMC Admin',senderRole:'admin',recipientUid:uid,createdAt,delivered:false,seen:false,broadcastId:bid});batch.set(doc(db,'conversations',cid),{conversationId:cid,updatedAt:createdAt,lastMessage:'📣 '+msg.substring(0,500),lastSenderUid:adminUser.uid,lastSenderName:'PJMC Admin',lastSeenByAdminAt:createdAt,broadcastId:bid},{merge:true});}
   await batch.commit();
  }
  await setDoc(doc(db,'broadcasts',bid),{broadcastId:bid,message:msg,recipientCount:ids.length,recipientUids:ids.map(uidFor),createdAt,createdByUid:adminUser.uid});
  await sendPush(ids.map(uidFor),'PJMC Broadcast',msg,'broadcast__'+bid,'broadcast',{url:'/firebase/firebase_msg.php'});
  broadcastOverlay.style.display='none';broadcastText.value='';broadcastSelectAll.checked=false;renderBroadcastList();showModal('Broadcast sent',ids.length+' students को broadcast भेज दिया गया।');
 }catch(e){showModal('Broadcast failed',e.message);}finally{broadcastSend.disabled=false;broadcastSend.textContent='Send Broadcast';}
}
async function loadAdminAnnouncements(){
 try{const snap=await getDocs(query(collection(db,'announcements'),orderBy('createdAt','desc'),limit(20)));adminAnnouncementData.clear();snap.forEach(s=>adminAnnouncementData.set(s.id,{id:s.id,...s.data()}));renderAdminAnnouncements();}catch(e){console.warn('Announcement admin load',e);}
}
function renderAdminAnnouncements(){if(!announcementAdminList)return;const arr=[...adminAnnouncementData.values()];announcementAdminList.innerHTML=arr.length?arr.map(a=>`<div class="announcement-admin-card"><b>${esc(a.title||'Announcement')}</b><div>${esc((a.body||'').substring(0,180))}</div><div>${a.active===false?'Inactive':'Active'}${a.pinned?' • Pinned':''}</div><button type="button" data-ann-disable="${esc(a.id)}">${a.active===false?'Activate':'Disable'}</button></div>`).join(''):'<div class="empty">अभी कोई announcement नहीं है।</div>';announcementAdminList.querySelectorAll('[data-ann-disable]').forEach(b=>b.onclick=async()=>{try{const id=b.dataset.annDisable;const item=adminAnnouncementData.get(id);await updateDoc(doc(db,'announcements',id),{active:item?.active===false,updatedAt:serverTimestamp()});loadAdminAnnouncements();}catch(e){showModal('Announcement',e.message);}});}
async function publishAnnouncement(){
 const title=announcementTitleInput.value.trim(),body=announcementBodyInput.value.trim();if(!title||!body){showModal('Announcement','Title और message दोनों भरें।');return;}announcementSend.disabled=true;announcementSend.textContent='Publishing…';
 try{const id=doc(collection(db,'announcements')).id;const hours=Number(announcementExpiry.value||48);const exp=new Date(Date.now()+hours*3600*1000);await setDoc(doc(db,'announcements',id),{title,body,pinned:announcementPinned.checked,active:true,createdAt:serverTimestamp(),expiresAt:Timestamp.fromDate(exp),createdByUid:adminUser.uid});let pushed=0;
 for(let offset=0;offset<students.length;offset+=20){
  const result=await sendPush(students.slice(offset,offset+20).map(s=>uidFor(s.id)),title,body,'announcement__'+id,'announcement',{announcementId:id});
  pushed+=Number(result?.diagnostics?.sent||0);
 }
 announcementTitleInput.value='';announcementBodyInput.value='';announcementPinned.checked=false;announcementAdminOverlay.style.display='none';await loadAdminAnnouncements();showModal('Announcement published','घोषणा प्रकाशित हो गई। '+pushed+' छात्रों को पुश भेजा गया।');}catch(e){showModal('Announcement failed',e.message);}finally{announcementSend.disabled=false;announcementSend.textContent='Publish Announcement';}
}

const PAGE_SIZE = 60;
let thread = null;
let readFrame = 0;
let searchHits = [];
let hitId = '';
const older = $('olderMessages');
const finder = $('threadFinder');
const findInput = $('threadQuery');

function clearChat(){
 const previous = thread;
 thread = null;
 cancelAnimationFrame(readFrame);
 readFrame = 0;
 clearTimeout(adminTypingTimer);
 clearTimeout(openConversation.typingTimer);
 clearTimeout(openConversation.previewTimer);
 for(const stop of [stopMessages,stopTyping,stopTypingPreview,stopReactions]) stop?.();
 stopMessages=stopTyping=stopTypingPreview=stopReactions=null;
 stopAdminPresence();
 stopVoiceRecording();
 previous?.observer?.disconnect();
 currentMessageForAction=null;
 replyTarget=null;
 hiddenMessageKeys.clear();
 currentClearAt=0;
 reactionData.clear();
 currentMessages=[];
 activeConversationId=null;
 activeStudent=null;
 hideNewMessages();
 for(const el of [typing,replyBar,emojiPicker,messageActions,clearActions,reactionPicker,attachmentSheet,forwardOverlay])el.style.display='none';
 if($('pjmcLegacyPinnedBar'))$('pjmcLegacyPinnedBar').style.display='none';
 clearSelectedFile();
 findInput.value='';finder.hidden=true;older.hidden=true;$('settingsRetry').hidden=true;
 searchHits=[];hitId='';
 messages.replaceChildren();
}

const personalViews=new Map();
async function loadAdminViewState(t){
 const uid=adminUser.uid;
 const [states,marker]=await Promise.allSettled([
  getDocs(query(collection(db,'messages_state'),where('uid','==',uid),where('cid','==',t.cid))),
  getDoc(doc(db,'chat_clears',t.cid+'__'+uid))
 ]);
 if(thread!==t)return;
 const cache=personalViews.get(t.cid)||{hidden:new Set(),clearAt:0};
 if(states.status==='fulfilled'){
  cache.hidden=new Set();
  states.value.forEach(d=>{const v=d.data();if(v.hidden)cache.hidden.add(v.messageId);});
 }
 if(marker.status==='fulfilled')cache.clearAt=marker.value.exists()?(marker.value.data().clearAt?.toMillis?.()||0):0;
 personalViews.set(t.cid,cache);
 for(const id of cache.hidden)hiddenMessageKeys.add(id);
 currentClearAt=cache.clearAt;
 $('settingsRetry').hidden=states.status==='fulfilled'&&marker.status==='fulfilled';
}
$('settingsRetry').onclick=()=>{const t=thread;if(t)openConversation(t.item,t.cid);};
function historyQuery(t,...bounds){
 const scope=currentClearAt?[where('createdAt','>',Timestamp.fromMillis(currentClearAt))]:[];
 return query(collection(db,'conversations',t.cid,'messages'),...scope,orderBy('createdAt','desc'),...bounds);
}
function historyControl(t){
 older.hidden=!(t.more||t.historyError);
 older.disabled=t.loading;
 older.textContent=t.historyError?'फिर कोशिश करें':t.loading?'लोड हो रहा है…':'↑ पुराने मैसेज';
}
function startHistory(t,boundary=null){
 const revision=++t.revision;
 stopMessages?.();
 stopMessages=onSnapshot(historyQuery(t,boundary?endAt(boundary):limit(PAGE_SIZE+1)),{includeMetadataChanges:true},snap=>{
  if(thread!==t||t.revision!==revision)return;
  let docs=snap.docs;
  if(!boundary){
   t.more=docs.length>PAGE_SIZE;
   docs=docs.slice(0,PAGE_SIZE);
   if(docs.length)t.cursor=docs[docs.length-1];
  }
  t.serverView=!snap.metadata.fromCache;
  const first=!t.ready;
  const stick=first||isAtBottom();
  const previousId=t.latest;
  t.ready=true;if(!t.pagePending){t.historyError=null;t.loading=false;}
  t.latest=docs[0]?.id;
  currentMessages=docs.slice().reverse().map(d=>({...d.data({serverTimestamps:'estimate'}),id:d.id}));
  historyControl(t);
  renderAdminCurrentMessages(stick);
  if(!first&&!stick&&previousId&&previousId!==t.latest){
   const before=docs.findIndex(d=>d.id===previousId);
   if(before>0){const count=docs.slice(0,before).filter(d=>d.data().senderUid!==adminUser.uid).length;if(count)showNewMessages(count);}
  }
  queueReadCheck();
  // Hold the oldest loaded document steady as new messages arrive.
  if(!boundary&&!t.pagePending&&t.more&&!snap.metadata.fromCache&&!t.cursor.metadata.hasPendingWrites)startHistory(t,t.cursor);
 },()=>{
  if(thread!==t||t.revision!==revision)return;
  t.loading=false;t.historyError=()=>startHistory(t,boundary);historyControl(t);
  if(!t.ready)messages.textContent='मैसेज लोड नहीं हुए।';
 });
}
async function loadOlder(){
 const t=thread;
 if(!t||t.loading)return;
 if(t.historyError){const retry=t.historyError;t.historyError=null;t.loading=true;historyControl(t);retry();return;}
 if(!t.more||!t.cursor)return;
 t.pagePending=true;t.loading=true;historyControl(t);
 try{
  const batch=await getDocsFromServer(historyQuery(t,startAfter(t.cursor),limit(PAGE_SIZE+1)));
  if(thread!==t)return;
  t.pagePending=false;
  const page=batch.docs.slice(0,PAGE_SIZE);
  t.more=batch.size>PAGE_SIZE;
  if(!page.length){t.loading=false;historyControl(t);return;}
  t.cursor=page[page.length-1];
  startHistory(t,t.cursor);
 }catch{
  if(thread!==t)return;
  t.pagePending=false;t.loading=false;t.historyError=()=>{t.loading=false;loadOlder();};historyControl(t);
 }
}
older.onclick=loadOlder;

function visibleAnchor(){
 const top=messages.getBoundingClientRect().top;
 for(const node of messages.querySelectorAll('.msg')){
  const r=node.getBoundingClientRect();
  if(r.bottom>top)return {id:node.id,offset:r.top-top};
 }
 return null;
}
function refreshSearch(move=0,jump=false){
 const term=findInput.value.trim().toLocaleLowerCase();
 searchHits=[];
 for(const node of messages.querySelectorAll('.msg')){
  const matched=!!term&&node.dataset.search.includes(term);
  node.classList.toggle('match',matched);node.classList.remove('current-match');
  if(matched)searchHits.push(node);
 }
 let index=searchHits.findIndex(n=>n.id===hitId);
 if(searchHits.length){
  index=index<0?searchHits.length-1:(index+move+searchHits.length)%searchHits.length;
  const n=searchHits[index];n.classList.add('current-match');hitId=n.id;
  if(jump)n.scrollIntoView({block:'center'});
 }else hitId='';
 $('threadCount').textContent=term?(searchHits.length?(index+1)+' / '+searchHits.length:'0 मिले'):'';
 $('findPrev').disabled=$('findNext').disabled=searchHits.length<2;
}
function closeFinder(){
 finder.hidden=true;findInput.value='';refreshSearch();$('findToggle').focus();
}
$('findToggle').onclick=()=>{if(!finder.hidden){closeFinder();return;}finder.hidden=false;findInput.focus();};
findInput.oninput=()=>{hitId='';refreshSearch(0,true);};
findInput.onkeydown=e=>{if(e.key==='Escape')closeFinder();if(e.key==='Enter'){e.preventDefault();refreshSearch(e.shiftKey?-1:1,true);}};
$('findPrev').onclick=()=>refreshSearch(-1,true);
$('findNext').onclick=()=>refreshSearch(1,true);
$('findClose').onclick=closeFinder;

function renderAdminCurrentMessages(stick=false){
 const t=thread;if(!t?.ready)return;
 const anchor=stick?null:visibleAnchor();
 const wanted=[];
 const nextCache=new Map();
 let lastDate='';
 for(const m of currentMessages){
  if(hiddenMessageKeys.has(m.id)||m.hiddenFor?.[adminUser.uid])continue;
  const stamp=JSON.stringify([m,renderReactions(m)]);
  const cached=t.nodes.get(m.id);
  const node=cached?.stamp===stamp?cached.node:renderAdminMessageNode(m);
  if(!node)continue;
  if(!cached||node!==cached.node){
   node.dataset.mid=m.id;
   node.dataset.search=[m.text,m.fileName,m.senderName].filter(Boolean).join(' ').toLocaleLowerCase();
  }
  nextCache.set(m.id,{node,stamp});
  const date=formatDate(m.createdAt);
  if(date&&date!==lastDate){
   const day=t.days.get(date)||reportText('div',date);
   day.className='day-label';t.days.set(date,day);wanted.push(day);lastDate=date;
  }
  wanted.push(node);
 }
 if(!nextCache.size){const empty=reportText('div','अभी कोई मैसेज नहीं है।');empty.className='empty';wanted.push(empty);}
 wanted.push(typing);
 const keep=new Set(wanted);
 for(const child of [...messages.childNodes])if(!keep.has(child))child.remove();
 let next=messages.firstChild;
 for(const child of wanted){if(child!==next)messages.insertBefore(child,next);next=child.nextSibling;}
 if(t.observer){
  for(const [id,old] of t.nodes)if(nextCache.get(id)?.node!==old.node){t.observer.unobserve(old.node);t.visible.delete(id);}
  for(const [id,item] of nextCache)if(t.nodes.get(id)?.node!==item.node)t.observer.observe(item.node);
 }
 t.nodes=nextCache;
 if(stick)messages.scrollTop=messages.scrollHeight;
 else if(anchor){
  const node=$(anchor.id);
  if(node)messages.scrollTop+=node.getBoundingClientRect().top-messages.getBoundingClientRect().top-anchor.offset;
 }
 if(!finder.hidden)refreshSearch();
}
function isDirectIncoming(t,m){
 const peer=t.item.student&&uidFor(t.item.student.id);
 return t.item.type!=='pair'&&!!peer&&t.cid===adminConversationId(peer)&&m.senderUid===peer&&
  (!m.recipientUid||m.recipientUid==='admin'||m.recipientUid===adminUser.uid)&&(!m.senderRole||m.senderRole==='student');
}
function queueReadCheck(){
 if(!readFrame)readFrame=requestAnimationFrame(()=>{readFrame=0;acknowledgeVisible();});
}
function acknowledgeVisible(){
 const t=thread;
 if(!t?.ready||!adminUser||document.visibilityState!=='visible'||!document.hasFocus()||!messages.clientHeight)return;
 if(reportsPanel.open||profileDialog.open||[overlay,forwardOverlay,broadcastOverlay,announcementAdminOverlay,clearActions].some(el=>el.style.display==='flex'))return;
 const frame=messages.getBoundingClientRect();
 const latest=currentMessages[currentMessages.length-1];
 const atEnd=isAtBottom();
 if(atEnd)hideNewMessages();
 // Use the received message time so a concurrent incoming message cannot be marked read.
 const known=allConversationDocs.get(t.cid)?.lastSeenByAdminAt?.toMillis?.()||0;
 if(atEnd&&t.serverView&&latest?.senderUid!==adminUser.uid&&latest?.createdAt?.toMillis?.()>known&&t.readId!==latest.id&&!t.readingMeta){
  t.readingMeta=true;
  setDoc(doc(db,'conversations',t.cid),{lastSeenByAdminAt:latest.createdAt},{merge:true})
   .then(()=>{t.readId=latest.id;}).catch(()=>{}).finally(()=>{t.readingMeta=false;if(thread===t&&t.latest!==latest.id)queueReadCheck();});
 }
 if(t.item.type==='pair')return;
 const seen=[];
 for(const m of currentMessages){
  if(!isDirectIncoming(t,m)||(m.seen&&m.delivered)||t.writing.has(m.id))continue;
  if(t.observer&&!t.visible.has(m.id))continue;
  const r=t.nodes.get(m.id)?.node.getBoundingClientRect();
  if(r&&r.bottom>frame.top&&r.top<frame.bottom)seen.push(m);
  if(seen.length===100)break;
 }
 if(!seen.length)return;
 const batch=writeBatch(db);
 for(const m of seen){
  t.writing.add(m.id);
  const patch={};
  if(!m.seen)Object.assign(patch,{seen:true,seenAt:serverTimestamp()});
  if(!m.delivered)Object.assign(patch,{delivered:true,deliveredAt:serverTimestamp()});
  batch.update(doc(db,'conversations',t.cid,'messages',m.id),patch);
 }
 batch.commit().catch(e=>console.warn('Message receipts',e)).finally(()=>{for(const m of seen)t.writing.delete(m.id);});
}
messages.addEventListener('scroll',()=>{
 const t=thread;if(!t?.ready)return;
 if(messages.scrollTop<=28&&t.lastScroll>messages.scrollTop&&t.more&&!t.historyError)loadOlder();
 t.lastScroll=messages.scrollTop;queueReadCheck();
},{passive:true});
window.addEventListener('focus',queueReadCheck);
document.addEventListener('visibilitychange',queueReadCheck);
document.addEventListener('close',queueReadCheck,true);
document.addEventListener('click',queueReadCheck);

function renderAdminReplyQuote(m){return m.replyToId?`<div class="reply-quote"><b>${esc(m.replyToSender||'Message')}</b>${esc(m.replyToText||'')}</div>`:'';}
function attachAdminGesture(el,m){let hold=null;const owner=thread;const open=()=>{if(thread!==owner||!el.isConnected)return;currentMessageForAction=m;actionDeleteEveryone.style.display='block';messageActions.style.display='flex';};el.addEventListener('contextmenu',e=>{e.preventDefault();open();});el.addEventListener('pointerdown',()=>{hold=setTimeout(open,520);});['pointerup','pointercancel','pointerleave'].forEach(ev=>el.addEventListener(ev,()=>clearTimeout(hold)));el.addEventListener('dblclick',()=>startAdminReply(m));}
function startAdminReply(m){replyTarget=m;replyTitle.textContent='Reply to '+(m.senderName||'Message');replyText.textContent=m.text||'';replyBar.style.display='flex';input.focus();messageActions.style.display='none';}

function renderReactions(m){
 const groups=reactionData.get(m.id)||{};const arr=Object.entries(groups).map(([emoji,v])=>({emoji,count:v.count,mine:v.mine})).filter(x=>x.count>0);if(!arr.length)return '';
 return '<div class="reaction-row">'+arr.map(x=>`<button class="reaction-pill" data-react-message="${esc(m.id)}" data-react-emoji="${esc(x.emoji)}">${esc(x.emoji)} ${x.count}</button>`).join('')+'</div>';
}
function startAdminReactionListener(){
 stopReactions?.();reactionData.clear();if(!activeConversationId)return;
 const owner=thread;stopReactions=onSnapshot(collection(db,'conversations',activeConversationId,'reactions'),snap=>{if(thread!==owner)return;reactionData.clear();snap.forEach(d=>{const v=d.data()||{},mid=v.messageId,e=v.emoji||'';if(!mid||!e)return;const g=reactionData.get(mid)||{};const row=g[e]||{count:0,mine:false};row.count++;if(v.uid===adminUser?.uid)row.mine=true;g[e]=row;reactionData.set(mid,g);});renderAdminCurrentMessages(isAtBottom());},()=>{});
}

function openReactionPicker(m){currentMessageForAction=m;messageActions.style.display='none';reactionPicker.style.display='flex';}
async function saveAdminReaction(emoji){const m=currentMessageForAction;if(!m||!activeConversationId||!adminUser)return;try{const id=activeConversationId+'__'+m.id+'__'+adminUser.uid;const ref=doc(db,'conversations',activeConversationId,'reactions',id);const existing=reactionData.get(m.id)||{};const mineEmoji=Object.keys(existing).find(e=>existing[e]?.mine);if(mineEmoji===emoji)await deleteDoc(ref);else await setDoc(ref,{cid:activeConversationId,messageId:m.id,uid:adminUser.uid,emoji,createdAt:serverTimestamp()},{merge:true});reactionPicker.style.display='none';}catch(e){showModal('Reaction failed',e.message);}}
function initEmojiPicker(){const emojis='😀 😃 😄 😁 😆 😅 😂 🙂 🙃 😉 😊 😍 😘 😎 🤩 🥳 😇 🤗 🤔 😐 😑 🙄 😏 😢 😭 😡 😱 😮 😴 🤝 👍 👎 👌 ✌️ ❤️ 🧡 💛 💚 💙 💜 🖤 🤍 💯 🔥 🎉 🙏 👏 💪 ✅ ❌ ⭐'.split(' ');emojiPicker.innerHTML=emojis.map(e=>`<button type="button" data-emoji="${esc(e)}">${e}</button>`).join('');emojiPicker.querySelectorAll('[data-emoji]').forEach(b=>b.onclick=()=>{const e=b.dataset.emoji;const st=input.selectionStart??input.value.length;input.value=input.value.slice(0,st)+e+input.value.slice(input.selectionEnd??st);input.focus();input.setSelectionRange(st+e.length,st+e.length);input.dispatchEvent(new Event('input'));});}
async function startVoiceRecording(){if(!activeConversationId||!navigator.mediaDevices?.getUserMedia){showModal('Voice unavailable','इस browser/device में voice recording उपलब्ध नहीं है।');return;}if(mediaRecorder){stopVoiceRecording();return;}const owner=thread;if(startVoiceRecording.pending)return;startVoiceRecording.pending=true;try{const stream=await navigator.mediaDevices.getUserMedia({audio:true});if(owner!==thread){stream.getTracks().forEach(x=>x.stop());return;}recordingStream=stream;const types=['audio/webm;codecs=opus','audio/webm','audio/ogg'];const mime=types.find(t=>MediaRecorder.isTypeSupported(t))||'';mediaRecorder=mime?new MediaRecorder(recordingStream,{mimeType:mime}):new MediaRecorder(recordingStream);recordingChunks=[];recordingStartedAt=Date.now();recordingBar.style.display='flex';micBtn.classList.add('recording');const tick=()=>{const s=Math.floor((Date.now()-recordingStartedAt)/1000);recordingTime.textContent=String(Math.floor(s/60)).padStart(2,'0')+':'+String(s%60).padStart(2,'0');};tick();recordingTimer=setInterval(tick,500);mediaRecorder.ondataavailable=e=>{if(e.data?.size)recordingChunks.push(e.data);};mediaRecorder.onstop=()=>{const type=mediaRecorder?.mimeType||'audio/webm';const ext=type.includes('ogg')?'ogg':'webm';const blob=new Blob(recordingChunks,{type:type.split(';')[0]});const file=new File([blob],`voice_${Date.now()}.${ext}`,{type:type.split(';')[0]});recordingChunks=[];recordingStream?.getTracks().forEach(t=>t.stop());recordingStream=null;mediaRecorder=null;clearInterval(recordingTimer);recordingTimer=null;recordingBar.style.display='none';micBtn.classList.remove('recording');if(thread===owner)chooseFile(file);};mediaRecorder.start(250);}catch(e){recordingStream?.getTracks().forEach(t=>t.stop());recordingStream=null;mediaRecorder=null;recordingBar.style.display='none';micBtn.classList.remove('recording');showModal('Microphone permission','Microphone permission allow करके फिर try करें।');}finally{startVoiceRecording.pending=false;}}
function stopVoiceRecording(){try{if(mediaRecorder&&mediaRecorder.state!=='inactive')mediaRecorder.stop();}catch(_){} }
async function openForwardPicker(){if(!currentMessageForAction)return;forwardList.innerHTML='<div class="empty">Destinations loading...</div>';forwardOverlay.style.display='flex';forwardSearch.value='';const dests=[];for(const st of students){const cid=adminConversationId(uidFor(st.id));dests.push({key:cid,title:st.student_name||'Student',sub:'Admin Chat',photo:st.photo_url||'../assets/images/default-usermsg.png',cid});}for(const [cid,pair] of approvedPairs){const s1=studentByUid(pair.studentA),s2=studentByUid(pair.studentB);if(s1&&s2)dests.push({key:cid,title:(s1.student_name||'Student')+' ↔ '+(s2.student_name||'Student'),sub:'Approved Student Chat',photo:s1.photo_url||s2.photo_url||'../assets/images/default-usermsg.png',cid});}cachedForwardDestinations=dests;renderForwardDestinations();}
function renderForwardDestinations(){const term=forwardSearch.value.trim().toLowerCase();forwardList.innerHTML='';const arr=cachedForwardDestinations.filter(d=>(d.title+' '+d.sub).toLowerCase().includes(term));if(!arr.length){forwardList.innerHTML='<div class="empty">कोई destination नहीं मिला।</div>';return;}arr.forEach(d=>{const row=document.createElement('div');row.className='forward-item';row.innerHTML=`<img src="${esc(d.photo)}" alt=""><div class="fi-main"><div class="fi-name">${esc(d.title)}</div><div class="fi-sub">${esc(d.sub)}</div></div>`;row.onclick=()=>forwardCurrentMessage(d);forwardList.appendChild(row);});}
async function forwardCurrentMessage(dest){
 const t=thread,m=currentMessageForAction;
 if(!t||!m||!dest||t.forwarding)return;
 const direct=dest.cid.startsWith('admin__');
 if(!direct&&!approvedPairs.has(dest.cid)){showModal('फ़ॉरवर्ड','इस छात्र चैट की मंज़ूरी उपलब्ध नहीं है।');return;}
 t.forwarding=true;
 try{
  const targets=direct?[dest.cid.slice(7)]:dest.cid.split('__');
  const c=doc(db,'conversations',dest.cid),ref=doc(collection(c,'messages'));
  const data={text:m.text||'',type:m.type||'text',senderUid:adminUser.uid,senderName:'PJMC Admin',senderRole:'admin',recipientUids:targets,
   recipientUid:targets.length===1?targets[0]:'',createdAt:serverTimestamp(),delivered:false,seen:false,forwarded:true,originalMessageId:m.id,originalConversationId:t.cid};
  if(m.fileUrl)Object.assign(data,{fileUrl:m.fileUrl,filePath:m.filePath||'',fileName:m.fileName||'',fileSize:m.fileSize||0,mime:m.mime||''});
  const preview={image:'📷 Photo',gif:'📷 Photo',video:'🎥 Video',audio:'🎙 Audio'}[data.type]||'↗ '+(m.text||m.fileName||'Message').slice(0,480);
  const batch=writeBatch(db);
  batch.set(ref,data);batch.set(c,{conversationId:dest.cid,updatedAt:serverTimestamp(),lastMessage:preview,lastSenderUid:adminUser.uid,lastSenderName:'PJMC Admin',lastSeenByAdminAt:serverTimestamp()},{merge:true});
  await batch.commit();
  if(thread===t){forwardOverlay.style.display='none';messageActions.style.display='none';}
  void sendPush(targets,'PJMC Admin',preview,dest.cid,'message',{messageId:ref.id});
 }catch(e){showModal('Forward failed',e.message);}finally{t.forwarding=false;}
}
function renderAdminMessageNode(m){
 if(currentClearAt && (m.createdAt?.toMillis?.()||0)<=currentClearAt)return null;
 if(hiddenMessageKeys.has(m.id) || (m.hiddenFor&&m.hiddenFor[adminUser?.uid]))return null;
 const d=document.createElement('div');d.id='legacy-msg-'+m.id;d.className='msg '+(m.senderRole==='admin'?'admin':'student')+(m.deletedForEveryone?' deleted':'');
 let body=(m.forwarded?'<div class="forwarded-label">↗ Forwarded</div>':'')+renderAdminReplyQuote(m)+`<div class="msg-text">${renderLegacyText(m.text||'')}</div>`+(m.edited?'<div style="font-size:10px;color:#758398">edited</div>':'')+(m.fileUrl?renderAdminMedia(m):'');
 if(m.deletedForEveryone||m.deletedForStudent)body+='<div class="deleted-note"><i>छात्र चैट में हटाया गया</i></div>';
 
 const meta=`<div class="msg-meta">${formatTime(m.createdAt)}${m.senderRole==='admin'?`<span class="ticks ${m.seen?'seen':''}">${m.seen?'✓✓':m.delivered?'✓✓':'✓'}</span>`:''}</div>`;const sender=activeConversationType==='pair'?'<div class="peer-name">'+esc(studentByUid(m.senderUid)?.student_name||m.senderName||'छात्र')+'</div>':'';
 d.innerHTML=sender+body+renderReactions(m)+meta;attachAdminGesture(d,m);return d;
}

function renderTabs(){chatTabs.innerHTML=''; if(!openTabs.length){chatTabs.style.display='none';return;} chatTabs.style.display='flex';openTabs.forEach(t=>{const b=document.createElement('button');b.className='chat-tab'+(t.key===activeConversationId?' active':'');b.textContent=t.title;b.onclick=()=>{const item=conversationActivity.get(t.key)||t.item;if(item)openConversation(item,t.key,t.title);};chatTabs.appendChild(b);});}
function openConversation(item,cid,sub){
 if(!cid||!item||(item.type==='pair'&&!approvedPairs.has(cid)))return;
 clearChat();
 activeConversationId=cid;
 activeConversationType=item.type||'studentAdmin';
 activeStudent=item.student||null;
 const t={cid,item,revision:0,nodes:new Map(),days:new Map(),visible:new Set(),writing:new Set(),lastScroll:0};
 thread=t;
 if('IntersectionObserver' in window)t.observer=new IntersectionObserver(entries=>{
  if(thread!==t)return;
  for(const x of entries){if(t.nodes.get(x.target.dataset.mid)?.node!==x.target)continue;
   if(x.isIntersecting)t.visible.add(x.target.dataset.mid);else t.visible.delete(x.target.dataset.mid);}
  queueReadCheck();
 },{root:messages});
 renderLegacyPinnedBar(cid);
 delete havatar.dataset.fallback;
 const tabTitle=item.type==='pair'?convLabel(item):(item.student?.student_name||'PJMC Admin');
 const idx=openTabs.findIndex(t=>t.key===cid);
 if(idx<0){
  openTabs.push({key:cid,title:tabTitle,item});
  if(openTabs.length>2)openTabs.shift();
 }
 renderTabs();

 appBox.classList.add('mobile-chat');
 welcome.style.display='none';
 header.style.display='flex';
 messages.style.display='block';
 composer.style.display='flex';

 if(item.type==='pair'){
  havatar.src=item.s1?.photo_url||'../assets/images/default-usermsg.png';
  hname.textContent=tabTitle;
  hsub.textContent='Approved • Student Chat';
 }else{
  havatar.src=item.student?.photo_url||'../assets/images/default-usermsg.png';
  hname.textContent=item.student?.student_name||'PJMC Admin';
  hsub.textContent='Loading...';

  startAdminPresence(item.student.id);
 }

 input.value='';
 send.disabled=true;
 clearSelectedFile();
 replyTarget=null;
 replyBar.style.display='none';

 messages.textContent='मैसेज लोड हो रहे हैं…';
 const boot=async()=>{
  try{await loadAdminViewState(t);}
  catch{if(thread===t){messages.textContent='चैट की दृश्यता सेटिंग लोड नहीं हुई।';t.loading=false;t.historyError=boot;historyControl(t);}return;}
  if(thread!==t)return;
  startHistory(t);
  startAdminReactionListener();

  stopTyping=onSnapshot(doc(db,'typing',cid),snap=>{
   if(thread!==t)return;
   if(!snap.exists()){
    typing.style.display='none';
    return;
   }
   const entry=snap.data();
   if(entry.uid&&entry.uid!==adminUser?.uid&&entry.isTyping===true&&Date.now()-Number(entry.updatedMs||0)<5000){
    typing.innerHTML='<div class="typing-dots"><i></i><i></i><i></i></div><span>typing...</span>';
    typing.style.display='flex';
    clearTimeout(openConversation.typingTimer);
    openConversation.typingTimer=setTimeout(()=>typing.style.display='none',5200);
   }else{
    typing.style.display='none';
   }
  },()=>typing.style.display='none');

  if(item.type!=='pair'){
   stopTypingPreview=onSnapshot(doc(db,'typing_preview',cid),snap=>{
    if(activeConversationId!==cid||!snap.exists())return;
    const t=snap.data();
    if(t.uid&&t.uid!==adminUser?.uid&&t.text&&Date.now()-Number(t.updatedMs||0)<5000){
     typing.innerHTML='<div class="typing-dots"><i></i><i></i><i></i></div><span>'+esc(t.text)+'</span>';
     typing.style.display='flex';
     clearTimeout(openConversation.previewTimer);
     openConversation.previewTimer=setTimeout(()=>typing.style.display='none',5200);
    }
   },()=>{});
  }
 };
 boot();
}
function openStudent(student){openConversation({type:'studentAdmin',student},adminConversationId(uidFor(student.id)),'Admin • Realtime');}


async function hideAdminForMe(m){
 if(!adminUser||!activeConversationId||!m?.id)return;
 const owner=thread;try{await setDoc(doc(db,'messages_state',activeConversationId+'__'+m.id+'__admin'),{cid:activeConversationId,messageId:m.id,uid:adminUser.uid,hidden:true,updatedAt:serverTimestamp()},{merge:true});if(thread===owner){hiddenMessageKeys.add(m.id);personalViews.get(owner.cid)?.hidden.add(m.id);renderAdminCurrentMessages(isAtBottom());messageActions.style.display='none';}}catch(e){showModal('Delete failed',e.message);}
}
async function deleteAdminForEveryone(m){
 if(!adminUser||!m?.id)return;
 try{await updateDoc(doc(db,'conversations',activeConversationId,'messages',m.id),{deletedForEveryone:true,deletedByUid:adminUser.uid,deletedAt:serverTimestamp()});messageActions.style.display='none';}catch(e){showModal('Delete failed',e.message);}
}
async function clearAdminChat(){
 if(!adminUser||!activeConversationId)return;
 const owner=thread;try{await setDoc(doc(db,'chat_clears',activeConversationId+'__'+adminUser.uid),{cid:activeConversationId,uid:adminUser.uid,clearAt:serverTimestamp(),updatedAt:serverTimestamp()},{merge:true});if(thread!==owner)return;personalViews.set(owner.cid,{hidden:new Set(hiddenMessageKeys),clearAt:Date.now()});clearActions.style.display='none';hideNewMessages();showModal('Chat cleared','यह chat केवल Admin की view से clear हुई है।');openConversation(owner.item,owner.cid,hname.textContent);}catch(e){showModal('Clear failed',e.message);}
}

function clearSelectedFile(){if(previewURL){URL.revokeObjectURL(previewURL);previewURL='';}selectedFile=null;fileInput.value='';cameraInput.value='';filePreview.style.display='none';filePreview.innerHTML='';syncSendButton();}
function chooseFile(file){
 if(!file)return;
 if(file.size>30*1024*1024){showModal('Attachment failed','File अधिकतम 30 MB रखें।');return;}
 if(previewURL)URL.revokeObjectURL(previewURL);
 selectedFile=file;
 const url=file.type.startsWith('image/')?URL.createObjectURL(file):'';
 previewURL=url;filePreview.style.display='block';
 filePreview.innerHTML=`<div class="fp-box">${url?`<img src="${url}" alt="">`:`<div style="font-size:26px">📎</div>`}<div style="min-width:0;flex:1"><b style="display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${esc(file.name)}</b><span style="color:#667781">${Math.max(1,Math.round(file.size/1024))} KB</span></div><button id="removeAdminFile">×</button></div>`;
 document.getElementById('removeAdminFile').onclick=clearSelectedFile;syncSendButton();
}
async function uploadAdminFile(file,cid){
 const fd=new FormData();fd.append('file',file);fd.append('conversation_id',cid);
 const r=await fetch('upload_msg.php',{method:'POST',body:fd,credentials:'same-origin',cache:'no-store'});
 const raw=await r.text();let data;try{data=JSON.parse(raw)}catch{throw new Error('Upload server ने valid JSON नहीं दिया: '+raw.substring(0,220));}
 if(!data.success)throw new Error(data.message||'Upload failed');return data;
}
function renderAdminMedia(m){
 if(!m.fileUrl)return '';
 try{if(!['http:','https:'].includes(new URL(m.fileUrl,location.href).protocol))return '';}catch{return '';}
 const k=m.type||m.kind;
 if(k==='image'||k==='gif')return `<img class="media-image" src="${esc(m.fileUrl)}" alt="${esc(m.fileName||'image')}">`;
 if(k==='video')return `<video class="media-video" preload="metadata" src="${esc(m.fileUrl)}" controls playsinline></video>`;
 if(k==='audio')return `<audio class="media-audio" preload="none" src="${esc(m.fileUrl)}" controls></audio>`;
 const icon=(m.mime||'').includes('pdf')?'📄':'📎';
 return `<a class="media-file" href="${esc(m.fileUrl)}" target="_blank" rel="noopener noreferrer"><span class="file-icon">${icon}</span><span><b>${esc(m.fileName||'Document')}</b><small style="display:block;color:#667781">${Math.max(1,Math.round((m.fileSize||0)/1024))} KB</small></span></a>`;
}
const profileDialog=$('studentDetails');
$('profileOpen').onclick=()=>{
 const item=thread?.item;if(!item)return;
 const body=$('studentDetailsBody');
 body.replaceChildren();
 for(const s of (item.type==='pair'?[item.s1,item.s2]:[item.student]).filter(Boolean)){
  const section=document.createElement('section');section.className='student-summary';
  section.append(reportText('h3',s.student_name||'छात्र'));
  const info=document.createElement('dl');
  for(const [label,value] of [['एडमिशन नं.',s.admission_no],['कक्षा',s.class],['सेक्शन',s.section],['रोल नं.',s.roll_no],['अभिभावक',s.father_name],['मोबाइल',s.mobile]]){
   if(value!=null&&String(value).trim())info.append(reportText('dt',label),reportText('dd',String(value)));
  }
  section.append(info);body.append(section);
 }
 profileDialog.showModal();
};
$('detailsClose').onclick=()=>profileDialog.close();
profileDialog.onclick=e=>{if(e.target===profileDialog)profileDialog.close();};
document.addEventListener('error',e=>{
 const img=e.target;
 if(!(img instanceof HTMLImageElement)||img.dataset.fallback||!(img.matches('.avatar,.havatar')||img.closest('.broadcast-item')))return;
 img.dataset.fallback='true';
 img.src='data:image/svg+xml,'+encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48"><rect width="48" height="48" rx="24" fill="#dee7f5"/><circle cx="24" cy="17" r="8" fill="#7186aa"/><path d="M7 44a17 17 0 0 1 34 0" fill="#7186aa"/></svg>');
},true);
const sendingChats=new Set();
let previewURL='';
function syncSendButton(){
 send.disabled=!thread||sendingChats.has(thread.cid)||!(input.value.trim()||selectedFile);
 send.textContent=thread&&sendingChats.has(thread.cid)?'…':'➤';
}
async function sendMessage(){
 const t=thread,user=adminUser;
 if(!t||!user||sendingChats.has(t.cid))return;
 const cid=t.cid,draft=input.value,text=draft.trim(),file=selectedFile,reply=replyTarget;
 if(!text&&!file)return;
 sendingChats.add(cid);syncSendButton();
 try{
  const media=file?await uploadAdminFile(file,cid):null;
  if(t.item.type==='pair'&&!approvedPairs.has(cid))throw new Error('इस चैट की मंज़ूरी वापस ली जा चुकी है।');
  const preview=media?({image:'📷 Photo',gif:'📷 Photo',video:'🎥 Video',audio:'🎙 Audio'}[media.kind]||'📎 '+media.name):text.slice(0,500);
  const targets=t.item.type==='pair'?[uidFor(t.item.s1.id),uidFor(t.item.s2.id)]:[uidFor(t.item.student.id)];
  const c=doc(db,'conversations',cid),ref=doc(collection(c,'messages'));
  const data={text,type:media?.kind||'text',senderUid:user.uid,senderName:'PJMC Admin',senderRole:'admin',
   recipientUids:targets,recipientUid:targets.length===1?targets[0]:'',createdAt:serverTimestamp(),delivered:false,seen:false};
  if(media)Object.assign(data,{fileUrl:media.url,filePath:media.path||'',fileName:media.name||file.name,fileSize:media.size||file.size,mime:media.mime||file.type});
  if(reply)Object.assign(data,{replyToId:reply.id,replyToText:(reply.text||reply.fileName||'').slice(0,500),replyToSender:reply.senderName||''});
  const batch=writeBatch(db);
  batch.set(ref,data);
  batch.set(c,{conversationId:cid,updatedAt:serverTimestamp(),lastMessage:preview,lastSenderUid:user.uid,lastSenderName:'PJMC Admin',lastSeenByAdminAt:serverTimestamp()},{merge:true});
  await batch.commit();
  if(thread===t){
   if(input.value===draft)input.value='';
   if(replyTarget===reply){replyTarget=null;replyBar.style.display='none';}
   if(selectedFile===file)clearSelectedFile();
  }
  void sendPush(targets,'PJMC Admin',preview,cid,'message',{messageId:ref.id});
  if(t.item.type!=='pair'&&(thread!==t||!input.value.trim())){
   const state={uid:user.uid,name:'PJMC Admin',updatedMs:Date.now()};
   Promise.all([setDoc(doc(db,'typing',cid),{...state,isTyping:false},{merge:true}),
    setDoc(doc(db,'typing_preview',cid),{...state,text:''},{merge:true})]).catch(()=>{});
  }
 }catch(e){showModal('मैसेज नहीं भेजा गया',convLabel(t.item)+' · '+(e.message||'फिर कोशिश करें।'));}
 finally{sendingChats.delete(cid);syncSendButton();if(thread===t)input.focus();}
}

function showModal(title,text){modalTitle.textContent=title;modalText.textContent=text;modalOk.style.display='none';overlay.style.display='flex';}
initEmojiPicker();
emojiBtn.onclick=()=>{emojiPicker.style.display=emojiPicker.style.display==='flex'?'none':'flex';};
micBtn.onclick=()=>mediaRecorder?stopVoiceRecording():startVoiceRecording();
recordingStop.onclick=()=>stopVoiceRecording();
actionReact.onclick=()=>{if(currentMessageForAction)openReactionPicker(currentMessageForAction);};
actionForward.onclick=()=>{if(currentMessageForAction)openForwardPicker();};
actionStar.onclick=legacyToggleStar;actionPin.onclick=legacyTogglePin;actionEdit.onclick=legacyEditMessage;
reactionPicker.addEventListener('click',e=>{const b=e.target.closest('[data-reaction]');if(b)saveAdminReaction(b.dataset.reaction);if(e.target===reactionPicker)reactionPicker.style.display='none';});
forwardClose.onclick=()=>forwardOverlay.style.display='none';forwardOverlay.onclick=e=>{if(e.target===forwardOverlay)forwardOverlay.style.display='none';};forwardSearch.oninput=renderForwardDestinations;
actionCancel.onclick=()=>messageActions.style.display='none';
messageActions.onclick=e=>{if(e.target===messageActions)messageActions.style.display='none';};
actionReply.onclick=()=>{if(currentMessageForAction)startAdminReply(currentMessageForAction);};
actionDeleteMe.onclick=()=>{if(currentMessageForAction)hideAdminForMe(currentMessageForAction);};
actionDeleteEveryone.onclick=()=>{if(currentMessageForAction)deleteAdminForEveryone(currentMessageForAction);};
headerMenuBtn.onclick=()=>{if(activeConversationId)clearActions.style.display='flex';};
clearCancel.onclick=()=>clearActions.style.display='none';
clearConfirm.onclick=clearAdminChat;
replyCancel.onclick=()=>{replyTarget=null;replyBar.style.display='none';};
messagesMode.onclick=()=>{messagesMode.classList.add('active');studentsMode.classList.remove('active');studentChatsMode.classList.remove('active');renderStudents();};
studentsMode.onclick=()=>{studentsMode.classList.add('active');messagesMode.classList.remove('active');studentChatsMode.classList.remove('active');renderStudents();};
studentChatsMode.onclick=()=>{studentChatsMode.classList.add('active');messagesMode.classList.remove('active');studentsMode.classList.remove('active');renderStudents();};
modalClose.onclick=()=>overlay.style.display='none';
function confirmAction(title,body,label,run){
 modalTitle.textContent=title;modalText.textContent=body;modalOk.textContent=label;modalOk.style.display='block';overlay.style.display='flex';
 modalOk.onclick=()=>{overlay.style.display='none';modalOk.onclick=null;run();};
}
requestToggle.onclick=()=>{requestList.style.display=requestList.style.display==='block'?'none':'block';statusRequestList.style.display='none';updateQueueState();};
statusToggle.onclick=()=>{statusRequestList.style.display=statusRequestList.style.display==='block'?'none':'block';requestList.style.display='none';updateQueueState();};
function updateQueueState(){
 requestToggle.setAttribute('aria-expanded',String(requestList.style.display==='block'));
 statusToggle.setAttribute('aria-expanded',String(statusRequestList.style.display==='block'));
}
attachBtn.onclick=()=>attachmentSheet.style.display='flex';
attachmentCancel.onclick=()=>attachmentSheet.style.display='none';
attachmentSheet.onclick=e=>{if(e.target===attachmentSheet)attachmentSheet.style.display='none';};
attachmentSheet.querySelectorAll('[data-pick]').forEach(b=>b.onclick=()=>{
 const k=b.dataset.pick;attachmentSheet.style.display='none';
 if(k==='camera'){cameraInput.click();return;}
 if(k==='voice'){startVoiceRecording();return;}
 fileInput.accept=({gif:'image/gif',gallery:'image/*,video/*',document:'.pdf,.txt,.zip,.doc,.docx,.xls,.xlsx,.ppt,.pptx',audio:'audio/*'})[k]||'*/*';
 fileInput.click();
});
fileInput.onchange=()=>chooseFile(fileInput.files?.[0]);
cameraInput.onchange=()=>chooseFile(cameraInput.files?.[0]);
search.oninput=renderStudents;
populateBroadcastFilters();renderBroadcastList();
broadcastClass.onchange=renderBroadcastList;broadcastSection.onchange=renderBroadcastList;broadcastSelectAll.onchange=()=>broadcastList.querySelectorAll('input[data-student-id]').forEach(x=>x.checked=broadcastSelectAll.checked);
broadcastBtn.onclick=()=>{renderBroadcastList();broadcastOverlay.style.display='flex';};broadcastClose.onclick=()=>broadcastOverlay.style.display='none';broadcastCancel.onclick=()=>broadcastOverlay.style.display='none';broadcastOverlay.onclick=e=>{if(e.target===broadcastOverlay)broadcastOverlay.style.display='none';};broadcastSend.onclick=sendBroadcast;
adminAnnouncementBtn.onclick=()=>{loadAdminAnnouncements();announcementAdminOverlay.style.display='flex';};adminAnnouncementClose.onclick=()=>announcementAdminOverlay.style.display='none';announcementCancel.onclick=()=>announcementAdminOverlay.style.display='none';announcementAdminOverlay.onclick=e=>{if(e.target===announcementAdminOverlay)announcementAdminOverlay.style.display='none';};announcementSend.onclick=publishAnnouncement;
updateNotifyToggle();
notifyBtn.onclick=async()=>{if(notificationsEnabled){notificationsEnabled=false;localStorage.setItem('pjmc_admin_notifications','0');updateNotifyToggle();}else await enableNotifications();};
newMessageBar.onclick=()=>{messages.scrollTop=messages.scrollHeight;hideNewMessages();queueReadCheck();};
let adminTypingTimer=null;
async function publishAdminTyping(){
  if(!adminUser||!activeStudent)return;
  const cid=activeConversationId,text=input===document.activeElement?input.value.trim().substring(0,500):'';
  try{
    await setDoc(doc(db,'typing',cid),{uid:adminUser.uid,name:'PJMC Admin',isTyping:!!text,updatedMs:Date.now()},{merge:true});
    await setDoc(doc(db,'typing_preview',cid),{uid:adminUser.uid,name:'PJMC Admin',text:'',updatedMs:Date.now()},{merge:true});
  }catch(e){}
}
input.oninput=()=>{
  emojiPicker.style.display='none';syncSendButton();clearTimeout(adminTypingTimer);adminTypingTimer=setTimeout(publishAdminTyping,120);};
input.onblur=()=>{clearTimeout(adminTypingTimer);publishAdminTyping();};
input.onkeydown=e=>{if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();sendMessage();}};
send.onclick=sendMessage;
back.onclick=()=>{clearChat();activeStudent=null;hideNewMessages();appBox.classList.remove('mobile-chat');welcome.style.display='flex';header.style.display='none';messages.style.display='none';composer.style.display='none';chatTabs.style.display='none';renderStudents();};

(async()=>{
  try{
    await firebaseLogin();
   
    startActivityListeners();
    startRequestListener();
    startStatusRequestListener();
    renderStudents();
    if(initialPair.startsWith('admin__')){const student=studentByUid(initialPair.slice(7));initialPair='';if(student)openStudent(student);}
  }catch(e){
    list.innerHTML='<div class="empty error">❌ Firebase Admin connection failed<br><br>'+esc(e.message)+'</div>';
  }
})();
</script>
</body>
</html>
