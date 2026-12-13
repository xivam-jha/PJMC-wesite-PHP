<?php
/* =========================================================
   PJMC WhatsApp-style Messaging
   File: msg.php

   Existing PHP login remains the identity.
   Existing working Firebase custom-token endpoint is reused.
   Change ONLY $firebaseTokenEndpoint if your working token file
   has another filename.
========================================================= */

error_reporting(E_ALL);
ini_set('display_errors','0');

if(session_status()===PHP_SESSION_NONE){
    /*
     * Existing Student Portal uses the named session below.
     * Without the same session name, $_SESSION['student_id'] stays empty
     * and the old relative redirect sent this page to /firebase/login.php,
     * which caused the 404 you were seeing.
     */
    session_name('PJMC_STUDENT_SESSION');
    session_start();
}

if(empty($_SESSION['student_id'])){
    if (($_GET['action']??'')==='report_message') {
        http_response_code(401); header('Content-Type: application/json; charset=utf-8');echo json_encode(['message'=>'छात्र चैट फिर से खोलें।'],JSON_UNESCAPED_UNICODE);exit;
    }
    header('Location: /student/login.php');
    exit;
}

require_once dirname(__DIR__).'/config.php';

$studentId=(string)$_SESSION['student_id'];
$studentUid='student_'.$studentId;
$studentName=(string)($_SESSION['student_name'] ?? 'Student');

if (empty($_SESSION['pjmc_report_csrf'])) {
    $_SESSION['pjmc_report_csrf'] = bin2hex(random_bytes(32));
}
if (($_GET['action'] ?? '') === 'report_message') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $reply = static function (int $code, string $message): void {
        http_response_code($code);
        echo json_encode(['ok' => $code === 200, 'message' => $message], JSON_UNESCAPED_UNICODE);
        exit;
    };
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') $reply(405, 'POST आवश्यक है।');
    if (!hash_equals($_SESSION['pjmc_report_csrf'], $_SERVER['HTTP_X_PJMC_REPORT'] ?? '')) $reply(403, 'चैट फिर से खोलें।');
    $input = json_decode(file_get_contents('php://input', false, null, 0, 24001), true);
    if (!is_array($input)) $reply(400, 'रिपोर्ट पढ़ी नहीं जा सकी।');
    $field = static function (string $name) use ($input): string {
        return isset($input[$name]) && is_string($input[$name]) ? trim($input[$name]) : '';
    };
    $cid = $field('cid'); $mid = $field('mid'); $category = $field('category'); $note = $field('note');
    $token = $field('token');
    if (!preg_match('/^[A-Za-z0-9_-]{1,150}$/D', $mid) || strlen($cid) > 140 ||
        !in_array($category, ['abuse','media','spam','threat','other'], true) ||
        mb_strlen($note,'UTF-8') > 500 || ($category === 'other' && $note === '')) $reply(422, 'श्रेणी और विवरण जाँचें।');

    $adminChat = $cid === 'admin__' . $studentUid;
    $members = explode('__', $cid);
    $peer = '';
    if (!$adminChat) {
        if (count($members) !== 2 || !in_array($studentUid, $members, true) ||
            $members[0] === $members[1] || strcmp($members[0], $members[1]) >= 0 ||
            !preg_match('/^student_[0-9]+__student_[0-9]+$/D', $cid)) $reply(403, 'यह आपकी चैट नहीं है।');
        $peer = $members[0] === $studentUid ? $members[1] : $members[0];
    }
    session_write_close();
    try {
        $existing = $conn->prepare('SELECT id FROM pjmc_chat_message_reports WHERE reporter_id=? AND conversation_id=? AND message_id=?');
        $existing->execute([$studentId, $cid, $mid]);
        if ($existing->fetchColumn()) $reply(200, 'इस मैसेज की रिपोर्ट एडमिन के पास पहुँच चुकी है।');
        $parts = explode('.', $token);
        if (strlen($token)>16000 || count($parts)!==3 || !preg_match('/^[A-Za-z0-9_.-]+$/D',$token)) $reply(401, 'चैट दोबारा खोलें।');
        $claims = json_decode((string)base64_decode(strtr($parts[1], '-_', '+/'), true), true);
        if (($claims['sub'] ?? '') !== $studentUid || ($claims['aud'] ?? '') !== 'pjmc-live-chat' ||
            ($claims['iss'] ?? '') !== 'https://securetoken.google.com/pjmc-live-chat') $reply(401, 'छात्र का लॉगिन दोबारा जाँचें।');
        // Firestore verifies this ID token and authorizes the read. No client-supplied message body is used.
        $docPath = 'projects/pjmc-live-chat/databases/(default)/documents/conversations/'.$cid.'/messages/'.$mid;
        if (!function_exists('curl_init')) $reply(503, 'होस्ट पर cURL उपलब्ध नहीं है।');
        $http = curl_init('https://firestore.googleapis.com/v1/'.$docPath);
        curl_setopt_array($http,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>12,
            CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'Accept: application/json']]);
        $body = curl_exec($http); $status = (int)curl_getinfo($http,CURLINFO_HTTP_CODE); curl_close($http);
        if ($status===404) $reply(404,'मैसेज अब उपलब्ध नहीं है।');
        if ($status===401 || $status===403) $reply(403,'इस मैसेज की पुष्टि नहीं हुई। चैट फिर से खोलें।');
        if ($status!==200 || !is_string($body)) $reply(503,'मूल मैसेज की पुष्टि अभी नहीं हुई। फिर कोशिश करें।');
        $document=json_decode($body,true);
        if (($document['name']??'')!==$docPath) $reply(503,'मूल मैसेज की पुष्टि नहीं हुई।');
        $data=$document['fields']??[];
        $sender=$data['senderUid']['stringValue']??'';
        $role=$data['senderRole']['stringValue']??'';
        if ($sender==='' || $sender===$studentUid || strlen($sender)>140 || ($adminChat ? $role!=='admin' : $sender!==$peer) ||
            !empty($data['deletedForEveryone']['booleanValue']) || ($adminChat && !empty($data['deletedForStudent']['booleanValue']))) {
            $reply(422,'केवल प्राप्त और उपलब्ध मैसेज रिपोर्ट कर सकते हैं।');
        }
        $insert=$conn->prepare('INSERT INTO pjmc_chat_message_reports
            (reporter_id,conversation_id,message_id,sender_uid,category,note,message_text,media_name,media_url,message_type,created_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');
        $saved=$insert->execute([$studentId,$cid,$mid,$sender,$category,$note,
            mb_substr($data['text']['stringValue']??'',0,8000,'UTF-8'),
            mb_substr($data['fileName']['stringValue']??'',0,255,'UTF-8'),
            mb_substr($data['fileUrl']['stringValue']??'',0,4000,'UTF-8'),
            mb_substr($data['type']['stringValue']??'text',0,32,'UTF-8')]);
        if (!$saved) $reply(503,'रिपोर्ट सेव नहीं हुई। फिर कोशिश करें।');
        $reply(200,'रिपोर्ट PJMC एडमिन को भेज दी गई।');
    } catch (Throwable $e) {
        $reply(503,'रिपोर्ट सेव नहीं हुई। एडमिन से रिपोर्ट टेबल की स्थापना जाँचने को कहें।');
    }
}

/* Existing working token endpoint */
$firebaseTokenEndpoint='firebase_token.php';

/* Same students table used by the working Admin Firebase page */
$students=[];
try{
    $q=$conn->query("
        SELECT id,student_name,admission_no,photo,class
        FROM students
        ORDER BY student_name ASC
    ");
    $students=$q->fetchAll(PDO::FETCH_ASSOC);
}catch(Throwable $e){ $students=[]; }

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
<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no">
<meta name="theme-color" content="#e9eef6">
<meta id="reportToken" content="<?=htmlspecialchars($_SESSION['pjmc_report_csrf'],ENT_QUOTES,'UTF-8')?>">
<title>PJMC Messages</title>
<style>
*{box-sizing:border-box}
html,body{margin:0;width:100%;height:100%;font-family:Arial,Helvetica,sans-serif}
body{overflow:hidden;background:#efeae2;color:#111b21}
button,input{font:inherit}
button{border:0}
.app{height:var(--pjmc-usable-height,100dvh);width:100%;display:flex;background:#fff}
.sidebar{width:390px;max-width:100%;display:flex;flex-direction:column;background:#fff;border-right:1px solid #d7dde0;min-height:0}
.sidebar-head{height:68px;flex:none;background:#fff;color:#128c5a;display:flex;align-items:center;padding:0 16px;border-bottom:1px solid #f0f0f0}
.head-title{font-size:23px;font-weight:800;color:#128c5a}.head-sub{display:none;font-size:11px;opacity:.8;margin-top:2px}
.search{padding:10px;background:#f0f2f5;border-bottom:1px solid #e2e6e8}
.search-box{height:42px;border-radius:22px;background:#fff;border:1px solid #e1e5e7;display:flex;align-items:center;padding:0 14px;gap:8px}
.search-box input{border:0;outline:0;width:100%;background:transparent;font-size:14px}
.list{flex:1;overflow:auto}
.row{height:76px;display:flex;align-items:center;gap:12px;padding:9px 14px;border-bottom:1px solid #edf0f2;cursor:pointer}
.row:hover{background:#f5f6f6}.avatar{width:54px;height:54px;border-radius:50%;object-fit:cover;background:#dfe5e7;flex:0 0 54px}
.info{min-width:0;flex:1}.top{display:flex;justify-content:space-between;gap:8px}
.name{font-size:15px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.time{font-size:10px;color:#667781}.preview{font-size:12px;color:#667781;margin-top:4px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.badge{min-width:20px;height:20px;padding:0 6px;border-radius:10px;background:#25d366;color:#fff;font-size:10px;font-weight:800;display:grid;place-items:center}
.pin{font-size:10px;color:#075e54;font-weight:700}.empty{padding:40px 20px;text-align:center;color:#667781}
.panel{flex:1;min-width:0;display:flex;flex-direction:column;background:#efeae2;position:relative}
.welcome{flex:1;display:flex;align-items:center;justify-content:center;text-align:center;background:#f0f2f5;color:#667781;padding:25px}
.header{height:68px;flex:none;background:#075e54;color:#fff;display:none;align-items:center;padding:0 10px;gap:10px}
.back{width:42px;height:42px;border-radius:50%;background:transparent;color:#fff;font-size:30px;cursor:pointer}
.havatar{width:42px;height:42px;border-radius:50%;object-fit:cover}.hname{font-size:16px;font-weight:800}.hsub{font-size:11px;opacity:.85}.header-menu-btn{margin-left:auto;background:transparent;color:#fff;font-size:24px;cursor:pointer;padding:5px}
.messages{display:none;flex:1;overflow:auto;padding:16px 7%;background:#efeae2;position:relative}
.msg{max-width:78%;padding:8px 10px;margin:4px 0;border-radius:8px;box-shadow:0 1px 1px rgba(0,0,0,.08);font-size:15px;line-height:1.4;word-break:break-word}
.msg.me{margin-left:auto;background:#d9fdd3}.msg.them{margin-right:auto;background:#fff}
.meta{font-size:12px;color:#667781;text-align:right;margin-top:3px}
.typing{display:none;align-self:flex-start;max-width:80%;margin:4px 0;padding:8px 12px 7px;background:#fff;color:#54656f;font-size:14px;line-height:1.35;border-radius:9px 9px 9px 2px;box-shadow:0 1px 1px rgba(0,0,0,.08);min-width:74px}.typing-wrap{display:flex;align-items:center;gap:7px}.typing-label{font-size:14px;color:#54656f;white-space:nowrap}.typing-dots{display:inline-flex;align-items:center;gap:3px;height:20px}.typing-dot{width:5px;height:5px;border-radius:50%;background:#667781;animation:typingWave 1.15s infinite ease-in-out}.typing-dot:nth-child(2){animation-delay:.16s}.typing-dot:nth-child(3){animation-delay:.32s}@keyframes typingWave{0%,60%,100%{transform:translateY(0);opacity:.45}30%{transform:translateY(-5px);opacity:1}}
.composer{display:none;flex:none;padding:12px 10px calc(12px + env(safe-area-inset-bottom,0px));background:#f7f9fa;gap:9px;align-items:center;border-top:1px solid #e5e9ec;box-shadow:0 -5px 18px rgba(15,35,45,.06)}
.input{flex:1;min-width:0;border:1px solid #e1e7e9;outline:0;border-radius:28px;padding:15px 17px;background:#fff;min-height:54px;font-size:16px;box-shadow:0 2px 8px rgba(20,40,50,.04)}
.send{width:54px;height:54px;flex:0 0 54px;border-radius:50%;background:linear-gradient(145deg,#21b66f,#07865b);color:#fff;font-size:22px;cursor:pointer;box-shadow:0 5px 14px rgba(7,134,91,.25)}.send:disabled{opacity:.45}
.overlay{position:fixed;inset:0;background:rgba(0,0,0,.45);display:none;align-items:center;justify-content:center;padding:20px;z-index:20}
.modal{width:min(390px,100%);background:#fff;border-radius:18px;padding:22px;box-shadow:0 15px 50px rgba(0,0,0,.25)}
.modal h3{margin:0 0 9px;font-size:19px}.modal p{margin:0 0 18px;color:#54656f;line-height:1.5;font-size:14px}
.actions{display:flex;gap:10px}.actions button{flex:1;padding:12px;border-radius:10px;cursor:pointer}
.cancel{background:#eef0f2}.request{background:#075e54;color:#fff}
.privacy-btn{background:#f2f5f3;color:#24352e;border:1px solid #e5eae7;padding:7px 10px;border-radius:18px;font-size:11px;font-weight:700;cursor:pointer}.privacy-btn:hover{background:rgba(255,255,255,.2)}
.ticks{font-size:11px;margin-left:3px;color:#667781}.ticks.seen{color:#53bdeb}
.privacy-overlay{position:fixed;inset:0;background:rgba(0,0,0,.45);display:none;align-items:flex-end;justify-content:center;z-index:150}.privacy-box{width:min(460px,100%);background:#fff;border-radius:18px 18px 0 0;padding:18px;box-shadow:0 -12px 45px rgba(0,0,0,.28)}.privacy-head{display:flex;justify-content:space-between;align-items:center}.privacy-head h3{margin:0;font-size:18px}.privacy-close{background:transparent;font-size:24px;cursor:pointer}.privacy-row{display:flex;align-items:center;gap:12px;padding:14px 0;border-bottom:1px solid #edf0f2}.privacy-row .pv-main{flex:1}.pv-title{font-weight:800;font-size:14px}.pv-sub{font-size:12px;color:#667781;line-height:1.4;margin-top:3px}.toggle{width:48px;height:28px;background:#cfd8dc;border-radius:18px;position:relative;cursor:pointer;flex:0 0 48px}.toggle::after{content:"";position:absolute;width:22px;height:22px;left:3px;top:3px;border-radius:50%;background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.2);transition:.18s}.toggle.on{background:#25d366}.toggle.on::after{transform:translateX(20px)}
.toast{position:fixed;left:50%;bottom:25px;transform:translateX(-50%);background:#111b21;color:#fff;padding:10px 15px;border-radius:20px;font-size:13px;display:none;z-index:30}

.status-wrap{display:none;padding:10px 12px 8px;background:#fff;border-bottom:1px solid #edf0f2}
.status-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:8px}
.status-title{font-size:12px;font-weight:800;color:#41525d}.status-add{border:0;background:#075e54;color:#fff;border-radius:16px;padding:6px 10px;font-size:11px;font-weight:700;cursor:pointer}
.status-list{display:flex;gap:10px;overflow-x:auto;padding:2px 1px 4px;scrollbar-width:none}.status-list::-webkit-scrollbar{display:none}
.status-item{width:62px;flex:0 0 62px;text-align:center;cursor:pointer}.status-ring{width:54px;height:54px;margin:auto;border-radius:50%;padding:2px;background:linear-gradient(135deg,#25d366,#128c7e)}
.status-ring.seen{background:#a7afb4}.status-ring.pending{background:#f0ad00}.status-ring.rejected{background:#e55353}.status-ring img{width:50px;height:50px;border-radius:50%;object-fit:cover;background:#dfe5e7;border:2px solid #fff}
.status-name{font-size:10px;margin-top:4px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;color:#54656f}.status-empty{font-size:10px;color:#8696a0;padding:4px 0}
.status-overlay{position:fixed;inset:0;background:rgba(0,0,0,.88);display:none;align-items:center;justify-content:center;padding:0;z-index:50}
.status-viewer{position:relative;width:min(520px,100vw);height:min(100vh,920px);background:#111;border-radius:0;overflow:hidden;display:flex;flex-direction:column;color:#fff}
.status-progress{position:absolute;left:10px;right:10px;top:8px;display:flex;gap:4px;z-index:12}.sv-progress-seg{height:3px;flex:1;border-radius:4px;background:rgba(255,255,255,.32);overflow:hidden}.sv-progress-fill{height:100%;width:0;background:#fff;border-radius:4px}
.status-view-head{position:relative;display:flex;align-items:center;gap:10px;padding:18px 12px 10px;color:#fff;z-index:10;background:linear-gradient(180deg,rgba(0,0,0,.55),transparent)}.status-view-head img{width:38px;height:38px;border-radius:50%;object-fit:cover}.status-view-head .svmeta{flex:1;min-width:0}.svname{font-weight:800;font-size:14px}.svtime{font-size:10px;opacity:.75;margin-top:2px}.svclose{border:0;background:transparent;color:#fff;font-size:28px;line-height:1;cursor:pointer;padding:4px 6px}.status-content{position:relative;flex:1;min-height:0;display:flex;align-items:center;justify-content:center;padding:12px;overflow:hidden;background:#000}.status-content img,.status-content video{max-width:100%;max-height:100%;width:auto;height:auto;object-fit:contain;border-radius:2px}.status-text{color:#fff;font-size:26px;line-height:1.45;text-align:center;white-space:pre-wrap;padding:28px}.status-caption{padding:10px 14px;color:#ddd;background:#111;font-size:13px;border-top:1px solid #222;z-index:11}.status-views{padding:10px 14px;color:#9ee7ff;background:#111;font-size:13px;cursor:pointer;border-top:1px solid #222;z-index:11}.status-view-list{display:none;padding:8px 14px;background:#111;color:#eee;max-height:180px;overflow:auto;z-index:11}.status-view-row{display:flex;align-items:center;gap:9px;padding:7px 0;border-bottom:1px solid #262626}.status-view-row:last-child{border-bottom:0}.status-view-row img{width:32px;height:32px;border-radius:50%;object-fit:cover}.status-view-name{font-size:12px;flex:1}.status-view-time{font-size:10px;color:#888}
.status-nav{position:absolute;top:0;bottom:0;width:34%;z-index:8;background:transparent;border:0;cursor:pointer;outline:0}.status-nav-left{left:0}.status-nav-right{right:0}.status-nav:focus{outline:0}
.status-compose{width:min(430px,100%);background:#fff;border-radius:18px;padding:18px}.status-compose h3{margin:0 0 10px}.status-compose textarea{width:100%;min-height:110px;border:1px solid #d7dde0;border-radius:12px;padding:12px;resize:vertical;outline:0}.status-compose input[type=file]{width:100%;margin-top:10px}.status-note{font-size:11px;color:#667781;line-height:1.45;margin:8px 0}.status-compose-actions{display:flex;gap:8px;margin-top:12px}.status-compose-actions button{flex:1;padding:11px;border-radius:10px;cursor:pointer;font-weight:700}.status-cancel{background:#edf0f2}.status-submit{background:#075e54;color:#fff}

.attach-btn{width:42px;height:42px;border-radius:50%;background:#fff;color:#54656f;font-size:25px;cursor:pointer;flex:0 0 42px;transform:rotate(45deg)}
.reply-bar{display:none;align-items:center;gap:8px;padding:7px 10px;background:#e9edef;border-left:4px solid #128c7e}.reply-body{flex:1;min-width:0}.reply-title{font-size:11px;color:#075e54;font-weight:700}.reply-text{font-size:11px;color:#54656f;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.reply-bar button{background:transparent;font-size:20px;color:#667781;cursor:pointer}
.file-preview{padding:7px 10px;background:#f0f2f5;border-top:1px solid #dde2e5;font-size:12px;color:#54656f}.file-preview .fp-box{display:flex;align-items:center;gap:8px;background:#fff;border-radius:10px;padding:7px 9px}.file-preview img{width:44px;height:44px;object-fit:cover;border-radius:7px}.file-preview button{margin-left:auto;background:transparent;font-size:19px;color:#c62828;cursor:pointer}
.attachment-sheet-backdrop,.action-sheet-backdrop{position:fixed;inset:0;background:rgba(0,0,0,.35);display:none;align-items:flex-end;z-index:100}
.attachment-sheet,.action-sheet{width:min(520px,100%);margin:auto auto 0;background:#fff;border-radius:18px 18px 0 0;padding:8px 10px 14px;box-shadow:0 -10px 35px rgba(0,0,0,.2);animation:sheetUp .18s ease-out}
.attachment-title,.action-sheet-title{font-size:12px;color:#667781;padding:10px 12px;border-bottom:1px solid #edf0f2}
.attachment-sheet button,.action-sheet button{display:block;width:100%;text-align:left;background:#fff;padding:14px 12px;border-bottom:1px solid #f0f2f5;cursor:pointer;font-size:14px}
.attachment-sheet button:last-child,.action-sheet .cancel{color:#54656f}.action-sheet .danger{color:#d32f2f}
.confirm-sheet{width:min(390px,100%);margin:auto auto 0;background:#fff;border-radius:18px 18px 0 0;padding:20px;box-shadow:0 -10px 35px rgba(0,0,0,.2)}
.confirm-sheet h3{margin:0 0 7px}.confirm-sheet p{margin:0;color:#667781;font-size:13px;line-height:1.45}
.confirm-actions{display:flex;gap:8px;margin-top:18px}.confirm-actions button{flex:1;padding:11px;border-radius:10px;background:#edf0f2;cursor:pointer}.confirm-actions button:last-child{background:#075e54;color:#fff}
.media-image{max-width:260px;max-height:280px;border-radius:9px;display:block}.media-video{max-width:280px;max-height:300px;border-radius:9px;display:block}
.media-file{display:flex;align-items:center;gap:10px;min-width:180px;padding:8px;border-radius:8px;background:rgba(255,255,255,.55);text-decoration:none;color:#111b21}.media-file .file-icon{font-size:26px}.media-audio{width:250px;max-width:100%}
.emoji-btn{width:42px;height:42px;border-radius:50%;background:#fff;color:#54656f;font-size:22px;cursor:pointer;flex:0 0 42px}.mic-btn{width:42px;height:42px;border-radius:50%;background:#128c7e;color:#fff;font-size:18px;cursor:pointer;flex:0 0 42px}.mic-btn.recording{background:#d32f2f;animation:micPulse 1s infinite}@keyframes micPulse{0%,100%{box-shadow:0 0 0 0 rgba(211,47,47,.22)}50%{box-shadow:0 0 0 8px rgba(211,47,47,0)}}
.recording-bar{display:none;align-items:center;gap:9px;padding:7px 10px;background:#fff1f1;border-top:1px solid #f1caca;color:#b71c1c;font-size:12px}.recording-dot{width:8px;height:8px;border-radius:50%;background:#d32f2f;animation:recBlink 1s infinite}@keyframes recBlink{50%{opacity:.3}}.recording-time{font-variant-numeric:tabular-nums;font-weight:800}.recording-stop{margin-left:auto;background:#d32f2f;color:#fff;padding:7px 10px;border-radius:8px;cursor:pointer}.emoji-picker{display:none;padding:8px 10px;background:#fff;border-top:1px solid #dde2e5;gap:5px;flex-wrap:wrap;max-height:130px;overflow:auto}.emoji-picker button{background:#f5f6f6;border:0;border-radius:10px;font-size:23px;width:40px;height:38px;cursor:pointer}.reaction-row{display:flex;gap:4px;margin-top:5px;flex-wrap:wrap}.reaction-pill{border:1px solid #d7dde0;background:#fff;border-radius:12px;padding:2px 7px;font-size:11px;cursor:pointer}.forwarded-label{font-size:10px;color:#667781;font-style:italic;margin-bottom:4px}.forward-overlay{position:fixed;inset:0;background:rgba(0,0,0,.45);display:none;align-items:flex-end;justify-content:center;z-index:140}.forward-box{width:min(520px,100%);max-height:82vh;background:#fff;border-radius:18px 18px 0 0;overflow:hidden;display:flex;flex-direction:column}.forward-head{padding:13px 15px;border-bottom:1px solid #edf0f2;display:flex;justify-content:space-between;align-items:center}.forward-head b{font-size:14px}.forward-close{background:transparent;font-size:22px;cursor:pointer}.forward-search{padding:9px 12px;background:#f0f2f5}.forward-search input{width:100%;border:0;border-radius:20px;padding:10px 13px;outline:0}.forward-list{overflow:auto}.forward-item{display:flex;align-items:center;gap:10px;padding:10px 14px;border-bottom:1px solid #edf0f2;cursor:pointer}.forward-item:hover{background:#f5f6f6}.forward-item img{width:46px;height:46px;border-radius:50%;object-fit:cover}.forward-item .fi-main{min-width:0;flex:1}.forward-item .fi-name{font-size:13px;font-weight:700}.forward-item .fi-sub{font-size:11px;color:#667781;margin-top:2px}
.message-reaction-picker{display:none;position:fixed;inset:0;background:rgba(0,0,0,.2);align-items:flex-end;justify-content:center;z-index:130}.reaction-sheet{width:min(420px,100%);background:#fff;border-radius:18px 18px 0 0;padding:12px}.reaction-title{font-size:12px;color:#667781;margin-bottom:8px}.reaction-grid{display:flex;justify-content:space-around;gap:8px}.reaction-grid button{background:#f5f6f6;border:0;border-radius:14px;font-size:28px;width:50px;height:48px;cursor:pointer}

.reply-quote{border-left:4px solid #128c7e;background:rgba(18,140,126,.08);padding:5px 8px;border-radius:5px;margin-bottom:5px;font-size:11px;color:#54656f}.reply-quote b{display:block;color:#075e54;margin-bottom:2px}.msg.deleted{font-style:italic;color:#667781!important;background:#f7f8f8!important}

@media(max-width:700px){
 .app{position:relative}.sidebar{width:100%;position:absolute;inset:0;z-index:2;padding-bottom:calc(64px + env(safe-area-inset-bottom,0px))}.mobile-nav{position:absolute;display:flex!important;left:0;right:0;bottom:0;height:calc(64px + env(safe-area-inset-bottom,0px));padding-bottom:env(safe-area-inset-bottom,0px);background:#fff;border-top:1px solid #e7e7e7;z-index:8}.app.mobile-chat .mobile-nav{display:none!important}
 .panel{position:absolute;inset:0;z-index:3;display:none}
 .app.mobile-chat .sidebar{display:none}.app.mobile-chat .panel{display:flex}
 .header{display:flex}.messages{padding:12px 10px}.msg{max-width:88%}
.new-message-bar{position:absolute;right:16px;bottom:86px;z-index:35;display:none;background:#fff;border:1px solid #d7dde0;color:#075e54;border-radius:20px;padding:8px 13px;box-shadow:0 4px 14px rgba(0,0,0,.16);cursor:pointer;font-size:12px;font-weight:800}.notify-btn{margin-left:auto;background:transparent;color:#172126;font-size:19px;cursor:pointer;padding:5px}
}


.mobile-nav{display:none}.mobile-nav button{position:relative;flex:1;min-width:0;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:5px;background:transparent;color:#59666d;font-size:12px;font-weight:700;min-height:68px;border-radius:18px;margin:4px 3px}.mobile-nav button.active{color:#087f50;background:#e4f8eb}.nav-ico{font-size:27px;line-height:29px}.nav-badge{position:absolute;top:3px;left:calc(50% + 7px);font-style:normal;min-width:18px;height:18px;padding:0 5px;border-radius:12px;background:#25a66a;color:#fff;font-size:10px;display:grid;place-items:center}.status-tab-screen{display:none;position:fixed;inset:0;background:#fff;z-index:80;flex-direction:column;padding-top:env(safe-area-inset-top,0px)}.status-tab-head{height:58px;display:flex;align-items:center;gap:15px;padding:0 14px;border-bottom:1px solid #eee}.status-tab-head b{font-size:20px;flex:1}.status-tab-head button{background:transparent;font-size:27px;min-width:44px;min-height:44px}.status-tab-help{padding:14px 16px 8px;color:#68777e;font-size:13px;font-weight:700}.status-tab-screen .status-wrap{display:block;border:0;padding:0 12px}.status-tab-screen .status-list{display:flex;flex-direction:column;overflow:auto;gap:0;padding:0}.status-tab-screen .status-item{width:100%;flex:none;display:flex;align-items:center;text-align:left;gap:13px;padding:10px 5px;border-bottom:1px solid #f1f1f1}.status-tab-screen .status-ring{width:54px;height:54px;flex:none;margin:0}.status-tab-screen .status-name{font-size:15px;flex:1;margin:0;color:#172126}.status-tab-screen .status-item:after{content:'›';font-size:25px;color:#879197;margin-left:auto}.status-tab-screen .status-head{padding:8px 3px}.status-tab-screen .status-title{font-size:15px}.status-tab-screen .status-add{font-size:12px;padding:8px 12px}.status-tab-screen .status-empty{font-size:13px;padding:15px}.profile-viewer{display:none;position:fixed;inset:0;background:rgba(0,0,0,.92);z-index:120;align-items:center;justify-content:center;flex-direction:column;color:#fff;gap:18px}.profile-viewer img{width:min(46vw,260px);height:min(46vw,260px);max-width:260px;max-height:260px;object-fit:cover;border-radius:50%;border:4px solid rgba(255,255,255,.92);box-shadow:0 14px 45px rgba(0,0,0,.35)}.profile-viewer button{position:absolute;top:calc(10px + env(safe-area-inset-top,0px));left:10px;background:transparent;color:white;font-size:38px;min-width:48px;min-height:48px}.profile-viewer div{font-size:18px;font-weight:700}

/* Accessibility and Android WebView refinements */
button,.toggle,.status-item{touch-action:manipulation}
.back,.header-menu-btn,.notify-btn,.privacy-btn,.emoji-btn,.mic-btn,.send,.attach-btn{min-width:44px;min-height:44px}
.msg-text{font-size:15px;line-height:1.5}
@media(prefers-reduced-motion:reduce){*,*::before,*::after{animation-duration:.01ms!important;animation-iteration-count:1!important;scroll-behavior:auto!important;transition-duration:.01ms!important}}
@media(max-width:700px){.app{height:var(--pjmc-usable-height,100dvh)}.composer{padding-bottom:calc(12px + env(safe-area-inset-bottom,0px));min-height:78px}.mobile-nav{height:calc(78px + env(safe-area-inset-bottom,0px));padding:3px 8px env(safe-area-inset-bottom,0px)}.sidebar{padding-bottom:calc(78px + env(safe-area-inset-bottom,0px))}.app.mobile-chat .mobile-nav{display:none!important}}


/* Full-screen video/document preview before upload */
.media-preview-screen{position:fixed;inset:0;z-index:245;background:#07090a;color:#fff;display:none;flex-direction:column;padding:calc(8px + env(safe-area-inset-top,0px)) 0 calc(10px + env(safe-area-inset-bottom,0px))}
.media-preview-top{display:flex;align-items:center;gap:14px;padding:10px 14px;min-height:66px}
.media-preview-top button{width:48px;height:48px;border-radius:50%;background:#171d20;color:#fff;font-size:30px}
.media-preview-top div{display:flex;flex-direction:column;gap:3px}.media-preview-top small{font-size:12px;color:#aeb8bc}
.media-preview-stage{flex:1;min-height:0;display:flex;align-items:center;justify-content:center;padding:12px;overflow:hidden}
.media-preview-stage video{max-width:100%;max-height:100%;width:auto;height:auto;object-fit:contain;border-radius:10px;background:#000}
.media-preview-stage .document-preview{display:flex;flex-direction:column;align-items:center;gap:12px;text-align:center;color:#e9edef}
.media-preview-stage .document-preview .doc-icon{font-size:72px}
.media-preview-bottom{display:flex;align-items:center;gap:10px;padding:12px 14px;background:#0b1012}
.media-preview-bottom input{flex:1;min-width:0;height:52px;border:0;border-radius:26px;background:#20272a;color:#fff;padding:0 17px;font-size:16px;outline:none}
.media-preview-bottom button{display:flex;align-items:center;gap:9px;justify-content:center;min-width:112px;height:56px;padding:0 18px;border-radius:30px;background:linear-gradient(135deg,#2bd576,#0b9f5b);box-shadow:0 5px 18px #0b9f5b55;color:#fff;font-size:16px;font-weight:800}
.media-preview-bottom button span{font-size:24px}
/* Premium media editor, chat settings, wallpaper and footer polish */

.image-editor-stage{position:relative}
.native-file-picker{position:fixed!important;left:-10000px!important;top:0!important;width:1px!important;height:1px!important;opacity:.01!important;display:block!important;visibility:visible!important;z-index:-1!important}
.text-edit-dialog{position:fixed;inset:0;z-index:260;display:none;align-items:center;justify-content:center;background:#0009;padding:20px}.text-edit-card{width:min(420px,100%);background:#fff;color:#17212b;border-radius:20px;padding:20px;box-shadow:0 16px 50px #0005}.text-edit-card h3{margin:0 0 14px}.text-edit-card textarea{width:100%;min-height:100px;resize:vertical;border:1px solid #d4dce0;border-radius:12px;padding:12px;font:16px inherit;box-sizing:border-box}.text-edit-card>div{display:flex;justify-content:flex-end;gap:10px;margin-top:14px}.text-edit-card button{padding:12px 16px;border-radius:22px;background:#eef2f3;color:#17212b;font-weight:700}.text-edit-card #photoTextApply{background:#0b9f5b;color:#fff}

.image-editor{position:fixed;inset:0;z-index:240;background:#050708;color:#fff;display:none;flex-direction:column;padding:calc(10px + env(safe-area-inset-top,0px)) 0 calc(10px + env(safe-area-inset-bottom,0px))}
.image-editor-top{display:flex;align-items:center;justify-content:space-around;gap:7px;padding:8px 10px;min-height:64px}
.image-editor-top button{width:48px;height:48px;border-radius:50%;background:#171d20;color:#fff;font-size:20px;display:grid;place-items:center}
.image-editor-stage{flex:1;min-height:0;display:flex;align-items:center;justify-content:center;padding:12px;overflow:hidden}
#editCanvas{max-width:100%;max-height:100%;object-fit:contain;touch-action:none;background:#111}
.image-editor-bottom{display:flex;flex-direction:column;gap:10px;padding:12px 14px 8px;background:#0b1012}
.image-editor-caption{width:100%;min-height:48px;border:0;border-radius:24px;background:#20272a;color:#fff;padding:12px 17px;font-size:16px;outline:none}
.image-editor-sendrow{display:flex;justify-content:flex-end;align-items:center;gap:12px}
.image-editor-send{min-width:116px;height:58px;padding:0 20px;border-radius:30px;background:linear-gradient(135deg,#2bd576,#0b9f5b);box-shadow:0 5px 18px #0b9f5b55;color:#fff;font-size:18px;font-weight:800;display:flex;align-items:center;justify-content:center;gap:9px}.image-editor-send span{font-size:16px}
.image-editor-hint{font-size:12px;color:#aeb8bc;padding:0 3px}
.chat-settings{position:fixed;inset:0;z-index:220;background:rgba(0,0,0,.45);display:none;align-items:flex-end;justify-content:center}
.chat-settings-box{width:min(520px,100%);background:#fff;border-radius:22px 22px 0 0;padding:18px 18px calc(18px + env(safe-area-inset-bottom,0px));box-shadow:0 -10px 35px #0002}
.chat-settings-box h3{margin:0 0 12px;font-size:19px}.chat-setting-action{width:100%;min-height:52px;text-align:left;padding:12px 10px;border-radius:12px;background:#fff;color:#18252b;display:flex;align-items:center;gap:12px;font-size:15px}.chat-setting-action:active{background:#eff8f3}.chat-setting-action.danger{color:#c62828}
.messages.wallpaper-custom{background-size:cover;background-position:center;background-repeat:no-repeat;background-attachment:local}
@media(max-width:700px){.image-editor-top button{width:44px;height:44px}.image-editor-bottom{padding-left:12px;padding-right:12px}}

#videoDownloadMode{padding:7px;border:1px solid #cbd5df;border-radius:8px;color:#17222e;background:white;max-width:55%}
.pj-photo-thumb,.pj-video-load{cursor:pointer}.pj-photo-thumb{padding:0;background:transparent;border:0}.pj-video-load{padding:10px;border:1px solid #ccd7dc;border-radius:11px;background:#edf4f5;color:#16434c}.pj-video-slot video{display:block;max-width:min(100%,280px)}
#chatTransfers{position:fixed;right:10px;top:max(10px,env(safe-area-inset-top));z-index:100020;display:grid;gap:6px;max-height:37vh;max-width:calc(100vw - 20px);overflow:auto}
.pj-transfer{background:#fff;color:#1a3038;border:1px solid #adc3ca;border-radius:14px;padding:10px 12px;box-shadow:0 4px 18px #1233;display:grid;grid-template-columns:1fr auto;gap:5px 10px;max-width:340px}
.pj-transfer strong{grid-column:1/-1;overflow-wrap:anywhere;font-size:13px}.pj-transfer span{grid-column:1}.pj-transfer progress{width:100%;align-self:center;height:6px;grid-column:1}.pj-transfer button{padding:5px 8px;border-radius:8px;background:#e8f1f5;color:#173e4e;grid-column:2;cursor:pointer}.pj-transfer [hidden],.pj-video-slot [hidden],#chatPhotoViewer[hidden]{display:none!important}
#chatPhotoViewer{position:fixed;inset:0;z-index:100030;background:#0f141a;color:white;display:flex;flex-direction:column}
#chatPhotoViewer header{padding:calc(9px + env(safe-area-inset-top,0px)) 12px 9px;display:flex;gap:10px;align-items:center;color:white;background:#1e2935}#chatPhotoViewer header span{margin-left:auto}#chatPhotoViewer button{padding:8px 12px;border-radius:9px;color:white;background:#344457;cursor:pointer}
#chatPhotoStage{flex:1;min-height:0;position:relative;display:flex;justify-content:center;align-items:center;overflow:hidden;touch-action:none;user-select:none}
#chatPhotoFull{max-width:100%;max-height:100%;width:auto;height:auto;object-fit:contain;pointer-events:none;transform-origin:center}
#editorSend,#mediaPreviewSend,#pjpSendGroup{height:auto;min-height:44px;max-width:100%;white-space:normal;overflow-wrap:anywhere}#mediaPreviewCaption{min-width:0}#mediaPreviewSend{flex:0 1 auto;max-width:58%}
:root{--ink:#22344e;--sub:#50627a;--accent:#325ca5;--edge:#d3deeb;--glass:rgba(250,252,255,.88)}
.app{color:var(--ink);background:radial-gradient(ellipse at 80% 5%,#e1e9fa,transparent 55%),#edf1f7;font-family:system-ui,-apple-system,"Noto Sans Devanagari",sans-serif}
.app .sidebar{background:linear-gradient(150deg,#f5f8fc,#e9eef6);border-color:var(--edge)}
.sidebar-head,.app .header,.app .composer,.app .mobile-nav,.search{background:var(--glass);border-color:var(--edge)}
.sidebar-head,.app .header,.app .composer,.app .mobile-nav{backdrop-filter:blur(15px);-webkit-backdrop-filter:blur(15px)}
.sidebar-head{gap:6px}.sidebar-head>div:first-child{flex:1}.sidebar-head .head-title{font-size:21px;color:#20365b;letter-spacing:-.04em;white-space:nowrap}
.sidebar-head .notify-btn,.sidebar-head .privacy-btn,.app .header-menu-btn{margin-left:0;border:1px solid var(--edge);background:rgba(255,255,255,.68);color:var(--accent);border-radius:14px}
.app .announcement-strip{color:#365680;background:#eaf0f9;min-height:34px;border-bottom:1px solid var(--edge)}
.search{padding:10px 14px}.search-box,.composer .input{background:#fff;border:1px solid var(--edge);box-shadow:inset 0 1px 3px #1d3b630b}
.app .row{height:73px;margin:2px 7px;padding:9px 10px;border:1px solid transparent;border-bottom-color:#d5deea;border-radius:14px}
.app .row:hover,.app .row.is-current{background:#ffffffbf;border-color:#cddbed}.name,.hname{color:var(--ink)}.row .preview,.row .time,.hsub{color:var(--sub)}
.contact-photo,.header-photo{border:0;border-radius:50%;padding:0;display:grid;place-items:center;flex:none;background:#e4ebf3;overflow:hidden;cursor:pointer;box-shadow:0 0 0 2px white,0 1px 6px #27466a35}
.contact-photo img,.header-photo img{display:block}.header-photo,.header-photo img{width:44px;height:44px}.row .avatar{width:48px;height:48px}
.app .badge,.app .nav-badge{background:#4166a4;color:white}.app .header{border-bottom:1px solid var(--edge);color:var(--ink);box-shadow:0 2px 10px #3044600b;z-index:1}.app .back,.app .header-menu-btn{color:var(--accent)}.app .header-menu-btn{font-size:22px}
.app .panel,.app .messages,.app .welcome{background-color:#e9eef5}.app .messages:not(.wallpaper-custom),.app .welcome{background-image:radial-gradient(ellipse at 0% 0%,#e1eaf9,transparent 51%),radial-gradient(ellipse at 100% 100%,#dcece9,transparent 48%),linear-gradient(120deg,#eef2f8,#e7ecf4)}
.app .messages{padding:18px clamp(14px,4vw,64px);scrollbar-width:thin}
.messages .msg{width:fit-content;min-width:4.5em;max-width:min(78%,38rem);box-sizing:border-box;margin-top:7px;margin-bottom:7px;padding:7px 11px 5px;border:1px solid #ffffffc9;color:var(--ink);box-shadow:0 2px 6px #213e6312;overflow-wrap:anywhere}
.messages .msg.them{background:linear-gradient(135deg,#fffffff5,#f8fbffe8);border-radius:17px 17px 17px 5px}
.messages .msg.me{background:linear-gradient(135deg,#e4efff,#d6e7fb);border-color:#c1d6ef;border-radius:17px 17px 5px 17px}
.msg .msg-text{white-space:pre-wrap;line-height:1.48}.msg .msg-text:empty{display:none}.messages .meta{font-size:10px;line-height:1.35;color:#4c607a;margin-top:3px;white-space:nowrap}.messages .ticks.seen{color:#175ba7}
.messages .pj-photo-thumb{display:block;max-width:100%;overflow:hidden;border-radius:11px}.messages .pj-photo-thumb img,.messages .pj-video-slot video{max-width:100%;border-radius:10px;display:block}.msg .pj-video-slot,.msg audio{max-width:100%}.msg .media-file{min-width:0;max-width:100%}.messages .pj-photo-thumb img{max-width:min(100%,260px)}
.app .composer{box-shadow:0 -3px 12px #27446a0b}.composer .input{min-width:0;color:var(--ink)}.app .mic-btn,.app .send,.image-editor #editorSend,.media-preview-screen #mediaPreviewSend{background:linear-gradient(145deg,#527ac0,#365d9c);color:#fff;box-shadow:0 2px 7px #304e791f}
.app .attach-btn,.app .emoji-btn{background:#fff;color:var(--accent);border:1px solid var(--edge)}.app .attach-btn{transform:none;font-size:19px}.app .mobile-nav button.active{background:#dfebfb;color:#31588e}
.app :focus-visible,.profile-viewer :focus-visible,.crop-frame:focus-visible{outline:3px solid #467ac1;outline-offset:2px}
#profileViewer{background:rgba(31,44,65,.38);backdrop-filter:blur(8px);padding:16px;color:var(--ink)}
.contact-card{position:relative;width:min(100%,350px);padding:30px 22px 20px;background:linear-gradient(140deg,#fffffffa,#e7eef8f5);border:1px solid white;border-radius:26px;box-shadow:0 16px 50px #23374d38;text-align:center}
#profileViewer #profileBack{position:absolute;left:auto;right:9px;top:8px;color:#40536c;font-size:23px;background:transparent;cursor:pointer}
#profileViewer #profileFullImage{width:96px;height:96px;box-shadow:0 5px 18px #33548924}
.contact-card h2{font-size:21px;margin:10px 0 5px;overflow-wrap:anywhere}.contact-card p{font-size:14px;color:#445e7f;margin:0}.contact-card dl{margin:18px 0 0}.contact-card dl div{display:flex;justify-content:space-between;gap:12px;border-top:1px solid var(--edge);padding:9px 0;font-size:14px}.contact-card dt{color:var(--sub);font-weight:500}.contact-card dd{margin:0;overflow-wrap:anywhere}
.media-preview-stage{position:relative}.crop-layer{position:absolute;overflow:hidden;z-index:2;touch-action:none;user-select:none;-webkit-user-select:none}
.crop-frame{position:absolute;border:2px solid white;box-shadow:0 0 0 500vmax #050b169e;cursor:move;touch-action:none;box-sizing:border-box;background-image:linear-gradient(to right,transparent calc(33.333% - .5px),#ffffffa0 33.333%,transparent calc(33.333% + .5px),transparent calc(66.667% - .5px),#ffffffa0 66.667%,transparent calc(66.667% + .5px)),linear-gradient(to bottom,transparent calc(33.333% - .5px),#ffffffa0 33.333%,transparent calc(33.333% + .5px),transparent calc(66.667% - .5px),#ffffffa0 66.667%,transparent calc(66.667% + .5px))}
.crop-handle{position:absolute;width:34px;height:34px}.crop-handle::after{content:"";position:absolute;inset:8px;border:solid #a8d6ff;border-width:0}
.crop-handle.nw,.crop-handle.ne{top:-9px}.crop-handle.sw,.crop-handle.se{bottom:-9px}.crop-handle.nw,.crop-handle.sw{left:-9px}.crop-handle.ne,.crop-handle.se{right:-9px}.crop-handle.nw::after{border-width:4px 0 0 4px}.crop-handle.ne::after{border-width:4px 4px 0 0}.crop-handle.sw::after{border-width:0 0 4px 4px}.crop-handle.se::after{border-width:0 4px 4px 0}.crop-handle.nw,.crop-handle.se{cursor:nwse-resize}.crop-handle.ne,.crop-handle.sw{cursor:nesw-resize}
.crop-tools,.video-actions{display:flex;align-items:center;justify-content:center;gap:6px;flex-wrap:wrap;padding:6px 9px;background:#142031;color:white}.crop-tools button,.video-actions button{border:1px solid #475b75;border-radius:9px;background:#233449;color:#f5f8ff;padding:6px 10px;min-height:38px;cursor:pointer}.crop-tools [aria-pressed=true],.crop-tools .apply{background:#345b91;border-color:#92b6df}.video-actions output{font-size:13px}.image-editor [hidden],.media-preview-screen [hidden],.contact-card [hidden],.chat-setting-action[hidden]{display:none!important}
.image-editor-top button{flex:0 1 44px;min-width:0}.image-editor-top button:disabled,.media-preview-screen button:disabled{opacity:.48}.image-editor,.media-preview-screen{background:#111923}.image-editor-bottom,.media-preview-bottom{background:#192331}
@media(max-width:700px){.messages .msg{max-width:86%}.app .messages{padding:12px}.app .composer{gap:5px;padding-left:7px;padding-right:7px}.app .header{gap:6px}.sidebar-head .head-title{font-size:20px}.crop-tools button{padding:4px 7px}.image-editor-top{gap:3px}}

#chatFind[hidden],#layerTools[hidden],#statusComposer [hidden],#statusViewer [hidden]{display:none!important}
#chatFind{border-block:1px solid #cbd9e9;background:linear-gradient(110deg,#f7fbfff5,#e6effaf5);padding:8px clamp(8px,2vw,24px);z-index:2;color:#263e5a;flex:none}
.find-line,.find-filters,.label-tools,.story-pickers,.story-themes,.story-draft-head,.story-reply-row{display:flex;align-items:center;gap:7px}
.find-line input,.story-reply-row input{flex:1;min-width:0}.find-line input,.find-filters select,.find-filters input{border:1px solid #c4d2e3;border-radius:12px;padding:8px;background:#fff;color:#233850;font:inherit;min-width:0}
.find-line button,.find-filters button{background:transparent;color:#305781;font-weight:700;min-width:36px;height:38px;border-radius:10px;cursor:pointer}.find-line button:disabled{opacity:.35}.find-line button:hover,.find-filters button:hover{background:#fff}
.find-filters{margin-top:6px;flex-wrap:wrap;font-size:12px}.find-filters input,.find-filters select{max-width:138px;padding:5px}.find-filters output{margin-left:auto;color:#496079}.messages .msg.find-active{outline:2px solid #5283c2;outline-offset:2px;box-shadow:0 0 0 5px #5294df22}
#photoInk{position:absolute;z-index:1;touch-action:none;user-select:none}.image-editor .crop-layer{z-index:3}.label-tools{justify-content:center;flex-wrap:wrap;background:#172536;padding:5px}.label-tools button{background:#30455e;color:#f8fbff;border-radius:10px;padding:6px 12px;min-height:35px}.text-edit-card{max-height:88dvh;overflow:auto}.text-edit-card textarea{color:#263752;background:#f5f8fc}
#decorTools select{background:#2c3e55;color:white;border:1px solid #506279;border-radius:8px;padding:6px}#stickerKeys button{padding:4px;min-width:31px}
#statusTabScreen{background:radial-gradient(ellipse at 0 0,#dfeaf9,transparent 58%),#edf2f7;color:#273b56;z-index:85;overflow:auto}
.status-tab-head,.status-tab-help,#statusTabContent{width:min(100%,680px);margin-inline:auto}.status-tab-head{background:#ffffffbc;color:#223956;border:1px solid #d4dfed;border-radius:0 0 22px 22px;flex:none}
.status-tab-head button{color:#395b8d}.status-tab-help{font-size:13px;padding:22px 18px 8px}
#statusTabContent .status-wrap{background:transparent;padding:6px 14px}.status-tab-screen .status-list{gap:8px}.status-tab-screen .status-item{width:100%;height:auto;min-height:76px;border:1px solid #d2dfed;border-radius:19px;background:linear-gradient(130deg,#ffffffed,#f3f7fcea);padding:9px 13px;box-shadow:0 4px 10px #263c5f0b}.status-tab-screen .status-item .status-name{text-align:left;font-weight:650}.status-name small{display:block;color:#55677c;font-size:12px;font-weight:450;margin-top:3px}.status-tab-screen .status-item .status-ring{background:linear-gradient(140deg,#417abd,#8b6bb4,#54a8a2)}.status-tab-screen .status-item .status-ring.seen{background:#aab8ca}.status-tab-screen .status-item .status-ring.pending{background:#bf943a}.status-tab-screen .status-item .status-ring.rejected{background:#b85876}
#statusComposer,#statusViewer{z-index:140;background:rgba(18,29,46,.64);backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);padding:10px}
#statusComposer .status-compose{width:min(100%,480px);max-height:calc(100dvh - 22px);overflow:auto;overscroll-behavior:contain;background:linear-gradient(142deg,#fcfdff,#e8eff8);color:#263954;padding:18px;border-radius:24px;border:1px solid #fff;box-shadow:0 18px 65px #101d333b}
.story-draft-head{justify-content:space-between;margin-bottom:10px}.story-draft-head h3{font-size:20px;margin:0}.story-draft-head button{background:transparent;color:#384e6b;font-size:24px;min-width:40px}
#storyPreview{height:clamp(125px,30dvh,260px);border-radius:17px;display:grid;place-items:center;color:white;overflow:hidden}#storyPreview img,#storyPreview video{width:100%;height:100%;object-fit:contain;min-height:0}.story-type{max-height:100%;max-width:100%;overflow:auto;text-align:center;white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.28;padding:12px;font-weight:650}
.story-pickers,.story-themes{flex-wrap:wrap;margin:9px 0}.story-pickers button,.story-themes button,#storyStopVoice,#storyStopUpload{padding:7px 10px;min-height:36px;border:1px solid #c9d8e9;background:#fff;border-radius:11px;color:#304967;cursor:pointer}
.story-themes button{min-width:34px;padding:3px 7px;border-radius:50%;background:var(--tone);color:white}.story-themes button[aria-pressed=true]{outline:2px solid #435d82;outline-offset:1px}
#statusComposer textarea{min-height:58px;color:#233850;background:#fff;width:100%;resize:vertical}#storyCount{display:block;text-align:right;color:#52667e;font-size:11px}.story-feedback{min-height:18px;color:#435875;font-size:13px;margin:6px 0}.status-compose #statusSubmit{background:#355e9b;color:white}.status-compose button:disabled{opacity:.5}
#storyProgress{width:100%;height:6px;accent-color:#456fa8}#statusViewerCard{height:min(94dvh,860px);border-radius:24px;background:#192438;box-shadow:0 14px 65px #14223c4d}
#svContent{background:radial-gradient(ellipse at top left,#364960,#142035 75%);touch-action:none}#svContent img,#svContent video{border-radius:8px}#svContent .status-text{max-height:100%;overflow:auto;overflow-wrap:anywhere;font-size:clamp(17px,3.5vh,30px);padding:15px}
#svPause,#svMute,#svClose{min-width:34px;min-height:36px;border-radius:11px;background:#ffffff16;color:white;font-size:18px}.status-view-head{background:#1c293de8}.status-progress{top:7px}.status-nav{top:65px;bottom:110px;touch-action:none}
#svCaption,#svViews,#svViewList,#storyReplyBar{background:#1a2738;color:#f2f5fb}#svCaption{overflow:auto;max-height:18dvh}.story-link{color:#c2ddff;display:block;text-decoration:underline;margin-top:4px}
#svViews{z-index:12;text-align:center}#svViewList{z-index:12;max-height:25dvh;overflow:auto}#storyReplyBar{z-index:12;padding:8px 12px calc(8px + env(safe-area-inset-bottom));border-top:1px solid #ffffff20}.story-reply-row input{border:1px solid #61728a;color:#fff;border-radius:17px;background:#29394f;padding:8px 12px}.story-reply-row button,#storyReplyEmojis button{background:#30455e;color:#fff;border-radius:12px;padding:6px 10px;min-height:32px}#storyReplyEmojis{display:flex;gap:4px;overflow:auto;margin-bottom:5px}#storyReplyNote{font-size:12px}.status-tab-screen .status-head{display:none}
@media(max-width:600px){#statusViewer{padding:0}#statusViewerCard{height:100dvh;width:100%;border-radius:0;padding-top:env(safe-area-inset-top)}#svProgress{top:calc(6px + env(safe-area-inset-top))}.find-line{gap:2px}.find-filters{gap:4px}.find-filters output{margin-left:0}}

.find-mark{color:#18345a;background:#ffe1a1;border-radius:3px}.status-tab-screen .status-item{flex:0 0 auto}.story-pickers button:focus-visible,.status-compose button:focus-visible{outline:2px solid #406fae}

.pj-report-dialog{box-sizing:border-box;width:min(92vw,490px);max-height:86dvh;padding:20px;border:1px solid #d1deee;border-radius:20px;background:linear-gradient(140deg,#fff,#edf3fa);color:#223650;box-shadow:0 18px 65px #15234140;overflow:auto;font:15px/1.45 system-ui,sans-serif}
.pj-report-dialog::backdrop{background:#18283e80;backdrop-filter:blur(5px)}.pj-report-dialog h2{margin:0 0 12px;font-size:20px}.pj-report-dialog label{display:block;margin:10px 0 4px;font-weight:600}
.pj-report-dialog select,.pj-report-dialog textarea{border:1px solid #c6d5e6;border-radius:10px;background:#fff;color:#233b58;padding:8px;max-width:100%;font:inherit}.pj-report-dialog textarea{width:100%;box-sizing:border-box;resize:vertical}
.pj-report-dialog blockquote{margin:9px 0;padding:7px 11px;background:#e4edf7;border-inline-start:3px solid #587db0;white-space:pre-wrap;overflow-wrap:anywhere;max-height:35dvh;overflow:auto}
.pj-report-dialog button,.report-entry{font:inherit;cursor:pointer;border:1px solid #c8d7e9;border-radius:10px;padding:7px 12px;background:white;color:#284a73}.pj-report-dialog button:disabled{opacity:.5}
.pj-report-dialog .report-primary{color:#fff;background:#365d97}.report-buttons{display:flex;flex-wrap:wrap;gap:7px;margin-top:10px}.pj-report-dialog output{display:block;color:#495d74;font-size:13px;margin:7px 0}.pj-report-dialog [hidden]{display:none!important}
#actionReport[hidden]{display:none!important}.report-entry{margin:4px 10px;text-align:left;font-size:13px;font-weight:650}.report-card{padding:12px 0;border-bottom:1px solid #ccd9e7}.report-card h3,.report-card p{margin:4px 0}.report-card h3{font-size:16px}.report-card p,.report-card a{overflow-wrap:anywhere}.report-card small{display:block;color:#53667c}.report-card a{color:#225e96}


/* Local dashboard contact visibility; independent of chat authorization. */
/* Hold a student row to manage visibility without a visible action button. */
.app .row.dashboard-contact-hold{touch-action:pan-y;-webkit-touch-callout:none;-webkit-user-select:none;user-select:none}
.app .row.dashboard-contact-hold .contact-photo,.app .row.dashboard-contact-hold img{touch-action:pan-y;-webkit-touch-callout:none;-webkit-user-drag:none}
.app .row.dashboard-contact-hold:focus-visible{outline:2px solid #527bc0;outline-offset:-2px}
#dashboardContactDialog[hidden]{display:none!important}
#dashboardContactDialog{position:fixed;inset:0;z-index:100040;display:grid;place-items:center;padding:20px;background:#34465a55;backdrop-filter:blur(9px);-webkit-backdrop-filter:blur(9px)}
.dashboard-contact-card{width:min(100%,360px);max-height:90dvh;overflow:auto;box-sizing:border-box;background:linear-gradient(145deg,#f9fbff,#e5edf7);border:1px solid #fff;border-radius:27px;padding:23px;color:#263c58;box-shadow:0 20px 58px #24395538,inset 2px 2px 4px #fff;text-align:center;animation:dashboardContactIn .18s ease-out}
@keyframes dashboardContactIn{from{opacity:0;transform:translateY(8px) scale(.97)}to{opacity:1;transform:none}}
#dashboardContactPhoto{width:68px;height:68px;border-radius:50%;object-fit:cover;border:3px solid white;box-shadow:0 5px 15px #2b4c7529}
.dashboard-contact-card h3{font-size:19px;margin:14px 0 8px}.dashboard-contact-card p{font-size:14px;line-height:1.55;color:#53657e;margin:0 0 12px;overflow-wrap:anywhere}.dashboard-contact-card strong{display:block;font-size:15px;margin:7px 0 12px;overflow-wrap:anywhere}
.dashboard-contact-actions{display:flex;gap:10px;margin-top:18px}.dashboard-contact-actions button{flex:1;min-width:0;min-height:45px;border-radius:14px;padding:10px 8px;font-weight:700;cursor:pointer;color:#405777;background:#edf2f9;box-shadow:3px 3px 8px #a5b5cc55,-3px -3px 8px #fff}.dashboard-contact-actions #dashboardContactConfirm{background:linear-gradient(145deg,#527bc0,#355d9d);color:#fff;box-shadow:0 4px 10px #355d9d35}.dashboard-contact-card button:focus-visible{outline:2px solid #527bc0;outline-offset:3px}
#dashboardContactError{color:#9b3341;font-size:12px;margin-top:9px}
@media(prefers-color-scheme:dark){.dashboard-contact-card{background:linear-gradient(145deg,#303e53,#202c3d);border-color:#44546b;color:#edf3ff;box-shadow:0 20px 58px #0e162855}.dashboard-contact-card p{color:#c0cee0}.dashboard-contact-actions button{background:#35445a;color:#e8effc;box-shadow:none}#dashboardContactError{color:#ffb0b5}}
</style>
</head>
<body>

<div class="app" id="app">
 <aside class="sidebar">
  <div class="sidebar-head">
   <div><div class="head-title">PJMC Chat</div><div class="head-sub">Realtime messaging</div></div><button class="notify-btn" id="cameraStatusBtn" type="button" aria-label="स्टेटस देखें या बनाएँ" title="स्टेटस">◉</button><button class="notify-btn" id="notifyBtn" type="button" title="Notifications">⋮</button><button class="privacy-btn" id="privacyBtn" type="button">Privacy</button>
  </div>
<div class="status-wrap">
   <div class="status-head"><div class="status-title">Status</div><button class="status-add" id="addStatus" type="button">+ My Status</button></div>
   <div class="status-list" id="statusList"><div class="status-empty">Status loading...</div></div>
  </div>
  
  <button class="announcement-strip" id="announcementBtn" type="button"><span>📢 Announcements</span><span class="announcement-badge" id="announcementBadge">0</span></button>

  <div class="search"><div class="search-box">🔎<input id="search" type="search" placeholder="Student खोजें..." autocomplete="off"></div></div>
  <div class="list" id="list"></div>
 </aside>

 <main class="panel">
  <div class="welcome" id="welcome"><div><div style="font-size:45px">💬</div><h2>PJMC Messages</h2><div>किसी student को चुनें।</div></div></div>

  <div class="header" id="header">
   <button class="back" id="back" type="button">‹</button>
   <button type="button" class="header-photo" id="headerProfile" aria-label="चैट प्रोफ़ाइल खोलें"><img class="havatar" id="havatar" alt=""></button>
   <div style="min-width:0;flex:1"><div class="hname" id="hname">Student</div><div class="hsub" id="hsub">Realtime</div></div><button class="header-menu-btn" id="chatSearchBtn" type="button" aria-controls="chatFind" aria-expanded="false" aria-label="इस chat में खोजें" title="Search in chat">⌕</button><button class="header-menu-btn" id="headerMenuBtn" type="button" aria-label="Chat options">⋮</button>
  </div>

  <section id="chatFind" role="search" aria-label="इस चैट में खोजें" hidden>
 <div class="find-line"><input type="search" id="findInput" aria-label="मैसेज या फ़ाइल खोजें" placeholder="इस चैट में खोजें…" autocomplete="off"><button id="findPrev" aria-label="पिछला नतीजा">↑</button><button id="findNext" aria-label="अगला नतीजा">↓</button><button id="findClose" aria-label="खोज बंद करें">×</button></div>
 <div class="find-filters"><select id="findType" aria-label="मैसेज का प्रकार"><option value="">सभी मैसेज</option><option value="image">फोटो / GIF</option><option value="video">वीडियो</option><option value="audio">ऑडियो</option><option value="document">दस्तावेज़</option><option value="link">लिंक</option></select><input id="findDate" aria-label="तारीख" type="date"><button id="findOlder" type="button" hidden>पुराने मैसेज खोजें</button><output id="findCount" aria-live="polite"></output></div></section>
  <div class="messages" id="messages"><div class="typing" id="typing"></div></div><button class="new-message-bar" id="newMessageBar" type="button">↓ New message</button>
  <div class="reply-bar" id="replyBar"><div class="reply-body"><div class="reply-title" id="replyTitle">Reply</div><div class="reply-text" id="replyText"></div></div><button id="replyCancel" type="button">×</button></div>
  <div class="emoji-picker" id="emojiPicker"></div>
  <div class="recording-bar" id="recordingBar"><span class="recording-dot"></span><span>Recording</span><span class="recording-time" id="recordingTime">00:00</span><button class="recording-stop" id="recordingStop" type="button">Stop</button></div>
  <div class="composer" id="composer">
   <button class="attach-btn" id="attachBtn" type="button" aria-label="फ़ाइल जोड़ें"><svg width="21" height="21" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m8 13 6.5-6.5a2.2 2.2 0 0 1 3.1 3.1l-8 8a4 4 0 0 1-5.7-5.6l9.1-9.1a5.5 5.5 0 0 1 7.8 7.8l-9 9" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></button>
   <button class="emoji-btn" id="emojiBtn" type="button" aria-label="Emoji">☺</button>
   <input class="input" id="input" type="text" placeholder="Type a message..." autocomplete="off">
   <button class="mic-btn" id="micBtn" type="button" aria-label="Voice">🎙</button>
   <button class="send" id="send" type="button" disabled>➤</button>
  </div>
  <input id="fileInput" type="file" class="native-file-picker" aria-label="Choose a file" accept="image/*,video/*,.pdf,.txt,.zip,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.mp3,.wav,.ogg,.m4a,.webm">
  <input id="cameraInput" type="file" class="native-file-picker" aria-label="Take a photo" accept="image/*" capture="environment">
  <div class="attachment-sheet-backdrop" id="attachmentSheet"><div class="attachment-sheet">
   <div class="attachment-title">Attach</div>
   <button type="button" data-pick="camera">📷 Camera</button>
   <button type="button" data-pick="gallery">🖼 Photo / Video</button>
   <button type="button" data-pick="gif">🎞 GIF</button>
   <button type="button" data-pick="document">📄 Document / PDF</button>
   <button type="button" data-pick="voice">🎙 Record Voice</button>
   <button type="button" data-pick="audio">🎧 Audio File</button>
   <button type="button" id="attachCancel">Cancel</button>
  </div></div>
  <div class="file-preview" id="filePreview" style="display:none"></div>
  <input id="wallpaperInput" type="file" class="native-file-picker" accept="image/*">
  <div class="chat-settings" id="chatSettings" aria-hidden="true"><div class="chat-settings-box"><h3>Chat settings</h3><label class="chat-setting-action" for="videoDownloadMode">वीडियो लोड करें <select id="videoDownloadMode"><option value="tap">टैप करने पर</option><option value="wifi">सिर्फ़ Wi-Fi पर स्वतः</option></select></label><button class="chat-setting-action" id="chooseWallpaper">🖼️ <span>Gallery से chat wallpaper चुनें</span></button><button class="chat-setting-action" id="resetWallpaper">🎨 <span>Default wallpaper</span></button><button class="chat-setting-action" id="otherChatTools" hidden>अन्य चैट टूल</button><button class="chat-setting-action danger" id="openClearChat">🗑️ <span>Clear chat</span></button><button class="chat-setting-action" id="closeChatSettings">✕ <span>Close</span></button></div></div>
  <div class="image-editor" id="imageEditor" aria-hidden="true"><div class="image-editor-top"><button id="editorClose" aria-label="Close">×</button><button id="editorCrop" title="Crop">⛶</button><button id="editorRotate" title="Rotate">↻</button><button id="editorText" title="Add text">T</button><button id="editorDraw" title="Draw">✎</button><button type="button" id="editorDecor" aria-label="इमोजी और फ़िल्टर" title="इमोजी और फ़िल्टर">☺</button><button type="button" id="editorUndo" title="पिछला बदलाव हटाएँ" aria-label="पिछला बदलाव हटाएँ" disabled>↶</button><button id="editorReset" title="Reset">⟲</button></div><div class="image-editor-stage"><canvas id="editCanvas"></canvas><canvas id="photoInk" aria-label="फोटो पर टेक्स्ट खिसकाएँ"></canvas></div><div class="crop-tools" id="photoCropTools" role="group" aria-label="क्रॉप अनुपात" hidden><button type="button" data-ratio="0">फ्री</button><button type="button" data-ratio="1">1:1</button><button type="button" data-ratio="1.3333333333333333">4:3</button><button type="button" data-ratio="1.7777777777777777">16:9</button><button type="button" data-ratio="0.5625">9:16</button><button type="button" id="photoCropCancel">रद्द करें</button><button type="button" class="apply" id="photoCropApply">लागू करें</button></div><div class="label-tools" id="decorTools" hidden><div id="stickerKeys" aria-label="इमोजी"><button type="button" data-sticker="❤️">❤️</button><button type="button" data-sticker="🎉">🎉</button><button type="button" data-sticker="✨">✨</button><button type="button" data-sticker="🙂">🙂</button><button type="button" data-sticker="📚">📚</button><button type="button" data-sticker="👍">👍</button></div><select id="photoFilter" aria-label="फोटो फ़िल्टर"><option value="none">मूल रंग</option><option value="mono">ब्लैक एंड व्हाइट</option><option value="warm">गर्म रंग</option><option value="cool">ठंडे रंग</option></select></div><div class="label-tools" id="layerTools" hidden><button type="button" data-label="edit">टेक्स्ट बदलें</button><button type="button" data-label="smaller" aria-label="आकार घटाएँ">A−</button><button type="button" data-label="bigger" aria-label="आकार बढ़ाएँ">A+</button><button type="button" data-label="delete">हटाएँ</button></div><div class="image-editor-bottom"><div class="image-editor-hint" id="editorHint">फोटो edit करें, फिर caption लिखकर भेजें।</div><input class="image-editor-caption" id="editorCaption" placeholder="Add a caption…" maxlength="2000"><div class="image-editor-sendrow"><span class="image-editor-hint" id="editorFileInfo"></span><button class="image-editor-send" id="editorSend" aria-label="Send photo">➤ <span>Send</span></button></div></div></div>
  <div class="text-edit-dialog" id="textEditDialog" aria-hidden="true"><div class="text-edit-card"><h3>फोटो पर टेक्स्ट लिखें</h3><textarea id="photoTextInput" maxlength="1000" placeholder="यहाँ अपना टेक्स्ट लिखें"></textarea><label for="photoTextSize" style="display:block;margin-top:12px;font-weight:700">Font size: <span id="photoTextSizeValue">48</span> px</label><input id="photoTextSize" type="range" min="8" max="1000" step="1" value="48" style="width:100%;margin:10px 0"><input id="photoTextSizeNumber" type="number" min="8" max="1000" step="1" value="48" aria-label="Font size in pixels" style="width:100%;padding:10px;border:1px solid #d4dce0;border-radius:10px;box-sizing:border-box"><div style="display:flex;gap:10px;align-items:center;justify-content:space-between;margin-top:10px"><label>Text colour <input id="photoTextColor" type="color" value="#ffffff" style="vertical-align:middle"></label><label>Font <select id="photoTextFont" style="padding:8px;border-radius:8px"><option value="Arial">Arial</option><option value="Georgia">Georgia</option><option value="Verdana">Verdana</option><option value="Impact">Impact</option><option value="serif">Serif</option><option value="monospace">Monospace</option></select></label></div><div><button type="button" id="photoTextCancel">Cancel</button><button type="button" id="photoTextApply">फोटो पर लगाएँ</button></div></div></div>
  <div class="media-preview-screen" id="mediaPreviewScreen" aria-hidden="true">
   <div class="media-preview-top"><button type="button" id="mediaPreviewClose" aria-label="Close">×</button><div><b id="mediaPreviewTitle">Preview</b><small id="mediaPreviewInfo"></small></div></div>
   <div class="media-preview-stage" id="mediaPreviewStage"></div>
   <div class="crop-tools" id="videoCropTools" role="group" aria-label="क्रॉप अनुपात" hidden><button type="button" data-ratio="0">फ्री</button><button type="button" data-ratio="1">1:1</button><button type="button" data-ratio="1.3333333333333333">4:3</button><button type="button" data-ratio="1.7777777777777777">16:9</button><button type="button" data-ratio="0.5625">9:16</button><button type="button" id="videoCropCancel">रद्द करें</button><button type="button" class="apply" id="videoCropApply">लागू करें</button></div><div class="video-actions" id="videoActions" hidden><button type="button" id="videoCropStart">वीडियो क्रॉप करें</button><button type="button" id="videoOriginal" hidden>मूल वीडियो</button><button type="button" id="videoExportCancel" hidden>रोकें</button><output id="videoCropStatus" aria-live="polite"></output></div>
   <div class="media-preview-bottom"><input id="mediaPreviewCaption" maxlength="2000" placeholder="Add a caption…"><button type="button" id="mediaPreviewSend"><span>➤</span> Send</button></div>
  </div>
 </main>
 <nav class="mobile-nav" id="mobileNav" aria-label="Main navigation">
  <button type="button" data-main-tab="chats" class="active"><span class="nav-ico">▤</span><span>Chats</span><i id="navUnread" class="nav-badge" style="display:none">0</i></button>
  <button type="button" data-main-tab="status"><span class="nav-ico">◉</span><span>Status</span><i id="navStatusCount" class="nav-badge" style="display:none">0</i></button>
  <button type="button" data-main-tab="calls"><span class="nav-ico">☎</span><span>Calls</span></button>
 </nav>
</div>
<div class="status-tab-screen" id="statusTabScreen" aria-hidden="true"><div class="status-tab-head"><button type="button" id="statusTabBack" aria-label="Back">‹</button><b>स्टेटस</b><button type="button" id="statusTabAdd" aria-label="स्टेटस बनाएँ">＋</button></div><div class="status-tab-help">हाल के अपडेट</div><div id="statusTabContent"></div></div>
<div class="profile-viewer" id="profileViewer" role="dialog" aria-modal="true" aria-labelledby="profileFullName" aria-hidden="true">
 <section class="contact-card"><button type="button" id="profileBack" aria-label="प्रोफ़ाइल बंद करें">×</button>
 <img id="profileFullImage" alt=""><h2 id="profileFullName"></h2><p role="status" id="profileStatus"></p>
 <dl id="profileDetails" hidden><div><dt>कक्षा</dt><dd id="profileClass"></dd></div><div><dt>एडमिशन नंबर</dt><dd id="profileAdmission"></dd></div></dl></section></div>

<div class="overlay" id="overlay">
 <div class="modal">
  <h3>Chat Permission Required</h3>
  <p id="modalText"></p>
  <div class="actions">
   <button class="cancel" id="cancel" type="button">Cancel</button>
   <button class="request" id="request" type="button">Request Friend Approval</button>
  </div>
 </div>
</div>
<div class="status-overlay" id="statusViewer">
 <div class="status-viewer" id="statusViewerCard">
  <div class="status-progress" id="svProgress"></div>
  <div class="status-view-head"><img id="svAvatar" src="../assets/images/default-usermsg.png" alt=""><div class="svmeta"><div class="svname" id="svName">Status</div><div class="svtime" id="svTime"></div></div><button id="svPause" type="button" aria-label="स्टेटस रोकें">Ⅱ</button><button id="svMute" type="button" aria-label="वीडियो की आवाज़ बदलें" hidden>🔊</button><button class="svclose" id="svClose" type="button" aria-label="Close">×</button></div>
  <div class="status-content" id="svContent"></div>
  <button class="status-nav status-nav-left" id="svPrev" type="button" aria-label="Previous status"></button>
  <button class="status-nav status-nav-right" id="svNext" type="button" aria-label="Next status"></button>
  <div class="status-caption" id="svCaption" style="display:none"></div>
  <div class="status-views" id="svViews" style="display:none"></div><div class="status-view-list" id="svViewList"></div><form id="storyReplyBar" hidden><div id="storyReplyEmojis"><button type="button" data-emoji="❤️">❤️</button><button type="button" data-emoji="😂">😂</button><button type="button" data-emoji="😮">😮</button><button type="button" data-emoji="🙏">🙏</button><button type="button" data-emoji="👏">👏</button><button type="button" data-emoji="🎉">🎉</button><button type="button" data-emoji="💯">💯</button><button type="button" data-emoji="😍">😍</button></div><div class="story-reply-row"><input id="storyReplyText" maxlength="400" placeholder="निजी जवाब…" aria-label="निजी जवाब"><button type="submit">भेजें</button></div><output id="storyReplyNote"></output></form>
 </div>
</div>
<div class="status-overlay" id="statusComposer" role="dialog" aria-modal="true" aria-labelledby="storyTitle">
 <div class="status-compose">
  <div class="story-draft-head"><h3 id="storyTitle">नया स्टेटस</h3><button id="storyCancelTop" aria-label="बंद करें">×</button></div>
 <div id="storyPreview"></div>
 <div id="storyInputs"><div class="story-pickers"><button id="storyPick">गैलरी</button><button id="storyCamera">कैमरा</button><button id="storyVoice">वॉइस</button><button id="storyEdit" hidden>फोटो एडिट करें</button><button id="storyRemove" hidden>मीडिया हटाएँ</button></div>
 <input id="statusFile" type="file" class="native-file-picker" accept="image/*,video/*" multiple><input id="storyCameraFile" type="file" class="native-file-picker" accept="image/*" capture="environment">
 <div id="storyThemes" class="story-themes" aria-label="बैकग्राउंड"><button data-theme="plain" style="--tone:#35425a" aria-label="सादा टेक्स्ट">Aa</button><button data-theme="blue" style="--tone:#477fba" aria-label="नीला">●</button><button data-theme="plum" style="--tone:#975f91" aria-label="बैंगनी">●</button><button data-theme="green" style="--tone:#38726e" aria-label="हरा">●</button></div>
 <textarea id="statusText" maxlength="700" aria-label="स्टेटस या कैप्शन"></textarea><small id="storyCount"></small></div>
 <div id="storyFeedback" class="story-feedback" role="status"></div><progress id="storyProgress" max="100" hidden></progress>
 <button id="storyStopUpload" hidden>अपलोड रोकें</button><button id="storyStopVoice" hidden>रिकॉर्डिंग पूरी करें</button>
 <div class="status-compose-actions"><button class="status-cancel" id="statusCancel">बंद करें</button><button class="status-submit" id="statusSubmit">मंज़ूरी के लिए भेजें</button></div>
 </div>
</div>
<div class="action-sheet-backdrop" id="messageActions"><div class="action-sheet"><div class="action-sheet-title">Message</div><button id="actionReply">↩ Reply</button><button id="actionReact">😀 React</button><button id="actionForward">↗ Forward</button><button id="actionStar">☆ Star / Unstar</button><button id="actionPin">📌 Pin / Unpin</button><button id="actionEdit">✏️ Edit message</button><button type="button" id="actionReport" hidden>⚑ रिपोर्ट करें</button><button id="actionDeleteMe">🗑 Delete for me</button><button id="actionDeleteEveryone" class="danger">🗑 Delete for everyone</button><button id="actionCancel" class="cancel">Cancel</button></div></div>
<div class="action-sheet-backdrop" id="clearActions"><div class="confirm-sheet"><h3>Clear chat?</h3><p>यह chat केवल आपकी side से clear होगी। दूसरी side की history नहीं हटेगी।</p><div class="confirm-actions"><button id="clearCancel">Cancel</button><button id="clearConfirm">Clear chat</button></div></div></div>
<div class="privacy-overlay" id="privacyOverlay"><div class="privacy-box">
  <div class="privacy-head"><h3>Privacy</h3><button class="privacy-close" id="privacyClose" type="button">×</button></div>
  <div class="privacy-row"><div class="pv-main"><div class="pv-title">Last Seen & Online</div><div class="pv-sub">OFF करने पर दूसरे students आपका online/last seen नहीं देख पाएँगे, और आप भी दूसरे students का presence नहीं देख पाएँगे।</div></div><button class="toggle on" id="lastSeenToggle" type="button" aria-label="Last Seen toggle"></button></div>
  <div class="privacy-row"><div class="pv-main"><div class="pv-title">Notifications</div><div class="pv-sub">नया message आने पर notification और हल्की sound मिलेगी।</div></div><button class="toggle" id="notifyToggle" type="button" aria-label="Notification toggle"></button></div>
</div></div>
<div class="message-reaction-picker" id="reactionPicker"><div class="reaction-sheet"><div class="reaction-title">Message reaction</div><div class="reaction-grid"><button data-reaction="❤️">❤️</button><button data-reaction="👍">👍</button><button data-reaction="😂">😂</button><button data-reaction="😮">😮</button><button data-reaction="😢">😢</button><button data-reaction="🙏">🙏</button></div></div></div>
<div class="forward-overlay" id="forwardOverlay"><div class="forward-box"><div class="forward-head"><b>Forward message</b><button class="forward-close" id="forwardClose" type="button">×</button></div><div class="forward-search"><input id="forwardSearch" type="search" placeholder="Student / Admin खोजें..." autocomplete="off"></div><div class="forward-list" id="forwardList"></div></div></div>
<div class="announcement-overlay" id="announcementOverlay">
 <div class="announcement-box">
  <div class="announcement-head"><div><b>Announcements</b><div class="announcement-sub">PJMC Official Updates</div></div><button id="announcementClose" type="button">×</button></div>
  <div class="announcement-list" id="announcementList"><div class="empty">Announcements loading...</div></div>
 </div>
</div>
<dialog class="pj-report-dialog" id="messageReportDialog" aria-labelledby="reportTitle"><form id="messageReportForm">
<h2 id="reportTitle">मैसेज की रिपोर्ट</h2><p>यह शिकायत PJMC एडमिन को मिलेगी।</p><blockquote id="reportExcerpt"></blockquote>
<label for="reportReason">कारण</label><select id="reportReason" required><option value="">कारण चुनें</option><option value="abuse">गाली या बदसलूकी</option><option value="media">अनुचित फोटो / वीडियो</option><option value="spam">स्पैम या भ्रामक लिंक</option><option value="threat">धमकी या परेशान करना</option><option value="other">अन्य कारण</option></select>
<label for="reportNote">विवरण</label><textarea id="reportNote" maxlength="500" rows="3" placeholder="ज़रूरत हो तो बताइए क्या हुआ…"></textarea><output id="reportFeedback" aria-live="polite"></output>
<div class="report-buttons"><button type="button" id="reportCancel">बंद करें</button><button type="submit" id="reportSend" class="report-primary">एडमिन को भेजें</button></div></form></dialog>
<div class="toast" id="toast"></div>

<script>
window.PJMC={
 myStudentId:<?=json_encode($studentId)?>,
 myUid:<?=json_encode($studentUid)?>,
 myName:<?=json_encode($studentName,JSON_UNESCAPED_UNICODE)?>,
 tokenEndpoint:<?=json_encode($firebaseTokenEndpoint)?>,
 students:<?=json_encode($students,JSON_HEX_TAG|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE)?>,
};
</script>

<aside id="chatTransfers" aria-label="फ़ाइल ट्रांसफ़र"></aside>
<div id="chatPhotoViewer" role="dialog" aria-modal="true" aria-label="चैट फोटो" hidden><header><button id="photoZoomClose" type="button">‹ वापस</button><span id="photoZoomLevel"></span><button id="photoZoomOut" type="button" aria-label="ज़ूम घटाएँ">−</button><button id="photoZoomIn" type="button" aria-label="ज़ूम बढ़ाएँ">＋</button></header><div id="chatPhotoStage"><img id="chatPhotoFull" alt="चैट फोटो" draggable="false"></div></div>
<script>
// Media tools shared by the student conversation and group screens on this page.
window.PJMCChatMedia = (() => {
 const by = id => document.getElementById(id);
 const transfers = new Map();
 const prefKey = 'pjmc.videoDownload.' + window.PJMC.myUid;
 const connection = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
 let preference = 'tap';
 try { if (localStorage.getItem(prefKey) === 'wifi') preference = 'wifi'; } catch {}
 const select = by('videoDownloadMode');
 select.value = preference;
 function wifiAllowed() {
   return preference === 'wifi' && navigator.onLine !== false && connection?.type === 'wifi' && !connection.saveData;
 }
 function formatSize(bytes) {
   const n = Number(bytes);
   if (!Number.isFinite(n) || n <= 0) return 'साइज़ उपलब्ध नहीं';
   return n >= 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB';
 }
 const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
 function urlFor(value) {
   try { if (!value) return ''; const url = new URL(value, location.href); return /^https?:$/.test(url.protocol) ? url.href : ''; } catch { return ''; }
 }
 function videoHTML(url, size, key) {
   const src = urlFor(url);
   if (!src) return '';
   return '<div class="pj-video-slot" data-video-key="'+esc(key)+'" data-video-url="'+esc(src)+'"><button type="button" class="pj-video-load">▶ वीडियो देखें · '+esc(formatSize(size))+'</button></div>';
 }
 function mountVideo(slot, manual) {
   if (slot.querySelector('video')) return;
   const video = document.createElement('video');
   video.controls = true; video.playsInline = true; video.className = 'media-video';
   video.preload = manual ? 'metadata' : 'auto';
   slot.dataset.manual = manual ? '1' : '0';
   slot.querySelector('button').hidden = true;
   video.onerror = () => {
     if (!slot.contains(video)) return;
     video.remove(); slot.querySelector('button').hidden = false;
     slot.querySelector('button').title = 'वीडियो लोड नहीं हुआ। फिर कोशिश करें।';
   };
   slot.append(video); video.src = slot.dataset.videoUrl;
   if (manual) video.play()?.catch(() => {});
 }
 function refreshVideos() {
   for (const slot of document.querySelectorAll('.pj-video-slot')) {
     if (wifiAllowed()) mountVideo(slot, false);
     else if (slot.dataset.manual !== '1') {
       const v = slot.querySelector('video');
       if (v) { v.pause(); v.onerror=null; v.removeAttribute('src'); v.load(); v.remove(); slot.querySelector('button').hidden=false; }
     }
   }
 }
 select.addEventListener('change', () => {
   preference=select.value==='wifi'?'wifi':'tap';
   try { localStorage.setItem(prefKey, preference); } catch {}
   refreshVideos();
 });
 connection?.addEventListener?.('change', refreshVideos);
 document.addEventListener('play', e => {
   const slot=e.target.closest?.('.pj-video-slot');
   if (slot) slot.dataset.manual='1';
 },true);
 // Firestore also redraws the list on receipts and reactions. Reuse the same player.
 function keepVideos(root) {
   const existing = new Map();
   for(const slot of root.querySelectorAll('.pj-video-slot')) {
     const video=slot.querySelector('video');
     if (video) existing.set(slot.dataset.videoKey,{slot,playing:!video.paused&&!video.ended});
   }
   return () => {
     for(const slot of root.querySelectorAll('.pj-video-slot')) {
       const old=existing.get(slot.dataset.videoKey);
       if(old && old.slot.dataset.videoUrl===slot.dataset.videoUrl) {
         slot.replaceWith(old.slot);
         if(old.playing)old.slot.querySelector('video').play()?.catch(()=>{});
       } else if(wifiAllowed()) mountVideo(slot,false);
     }
   };
 }
 const viewer=by('chatPhotoViewer'), stage=by('chatPhotoStage'), photo=by('chatPhotoFull');
 let scale=1, x=0, y=0, tap=null, tracked=false, closing=false, previousFocus=null;
 const pointers=new Map();
 function clamp(v,min,max){ return Math.max(min,Math.min(max,v)); }
 function apply() {
   const maxX=Math.max(0,(photo.offsetWidth*scale-stage.clientWidth)/2);
   const maxY=Math.max(0,(photo.offsetHeight*scale-stage.clientHeight)/2);
   x=clamp(x,-maxX,maxX); y=clamp(y,-maxY,maxY);
   photo.style.transform='translate('+x+'px,'+y+'px) scale('+scale+')';
   by('photoZoomLevel').textContent=Math.round(scale*100)+'%';
 }
 function zoomAt(value, from, to=from) {
   const r=stage.getBoundingClientRect(), cx=r.left+r.width/2, cy=r.top+r.height/2;
   const next=clamp(value,1,6), ratio=next/scale;
   x=to.x-cx-(from.x-cx-x)*ratio; y=to.y-cy-(from.y-cy-y)*ratio;
   scale=next; apply();
 }
 function centerZoom(value) {const r=stage.getBoundingClientRect();zoomAt(value,{x:r.left+r.width/2,y:r.top+r.height/2});}
 function openPhoto(img) {
   previousFocus=document.activeElement;scale=1;x=y=0;tap=null;pointers.clear();
   viewer.hidden=false;photo.alt=img.alt||'चैट फोटो';photo.onload=apply;photo.src=img.currentSrc||img.src;
   apply();by('photoZoomClose').focus();
   try{history.pushState({pjmcPhotoZoom:true},'',location.href);tracked=true;}catch{tracked=false;}
 }
 function hidePhoto(){viewer.hidden=true;closing=false;tracked=false;pointers.clear();tap=null;photo.removeAttribute('src');if(previousFocus?.isConnected)previousFocus.focus();}
 function closePhoto(){
   if(closing)return;
   if(tracked && history.state?.pjmcPhotoZoom){closing=true;history.back();}else hidePhoto();
 }
 window.addEventListener('popstate',e=>{if(!viewer.hidden){e.stopImmediatePropagation();hidePhoto();}},true);
 by('photoZoomClose').onclick=closePhoto;
 by('photoZoomIn').onclick=()=>centerZoom(scale*1.5);
 by('photoZoomOut').onclick=()=>centerZoom(scale/1.5);
 window.addEventListener('keydown',e=>{
   if(viewer.hidden)return;
   if(e.key==='Escape'){e.preventDefault();e.stopImmediatePropagation();closePhoto();}
   if(e.key==='Tab'){const first=by('photoZoomClose'),last=by('photoZoomIn');
     if(e.shiftKey&&document.activeElement===first){e.preventDefault();last.focus();}
     else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first.focus();}
   }
 },true);
 window.addEventListener('resize',()=>{if(!viewer.hidden)apply();});
 const mid=(a,b)=>({x:(a.x+b.x)/2,y:(a.y+b.y)/2});
 const distance=(a,b)=>Math.hypot(a.x-b.x,a.y-b.y);
 stage.onpointerdown=e=>{
   if (e.button!==0 || pointers.size>=2)return;
   stage.setPointerCapture(e.pointerId);
   pointers.set(e.pointerId,{x:e.clientX,y:e.clientY,originX:e.clientX,originY:e.clientY,gesture:false});
   if(pointers.size===2){tap=null;for(const p of pointers.values())p.gesture=true;}
 };
 stage.onpointermove=e=>{
   const p=pointers.get(e.pointerId);if(!p)return;
   const old={x:p.x,y:p.y}, other=[...pointers.values()].find(v=>v!==p);
   p.x=e.clientX;p.y=e.clientY;
   if(Math.hypot(p.x-p.originX,p.y-p.originY)>8)p.gesture=true;
   if(other){const d=distance(old,other);if(d>1)zoomAt(scale*distance(p,other)/d,mid(old,other),mid(p,other));}
   else if(scale>1){x+=p.x-old.x;y+=p.y-old.y;apply();}
 };
 stage.onpointerup=e=>{
   const p=pointers.get(e.pointerId);pointers.delete(e.pointerId);if(!p||p.gesture)return;
   const now=performance.now();
   if(tap && now-tap.time<360 && distance(p,tap)<35){zoomAt(scale>1?1:2.5,p);tap=null;}
   else tap={x:p.x,y:p.y,time:now};
 };
 stage.onpointercancel=stage.onlostpointercapture=e=>{pointers.delete(e.pointerId);};
 document.addEventListener('click',e=>{
   const thumb=e.target.closest?.('[data-chat-photo]');
   if(thumb){e.preventDefault();openPhoto(thumb.matches('img')?thumb:thumb.querySelector('img'));return;}
   const load=e.target.closest?.('.pj-video-load');if(load)mountVideo(load.parentElement,true);
 });
 function upload(job,onProgress){
   return new Promise((resolve,reject)=>{
     const xhr=new XMLHttpRequest(); job.xhr=xhr;
     xhr.open('POST','upload_msg.php');xhr.timeout=300000;
     xhr.upload.onprogress=e=>onProgress(e.lengthComputable?Math.round(e.loaded*100/e.total):null);
     xhr.onload=()=>{let data;try{data=JSON.parse(xhr.responseText);}catch{}
       if(xhr.status>=200&&xhr.status<300&&data?.success&&data.url)resolve(data);
       else reject(Error(data?.message||'सर्वर ने अपलोड स्वीकार नहीं किया।'));
     };
     xhr.onerror=()=>reject(Error('नेटवर्क टूट गया।'));
     xhr.ontimeout=()=>reject(Error('अपलोड का समय समाप्त हुआ।'));
     xhr.onabort=()=>reject(Error('अपलोड रद्द हुआ।'));
     const form=new FormData();form.append('file',job.file);form.append('conversation_id',job.cid);xhr.send(form);
   });
 }
 function startTransfer({cid,name,file,publish,onDone}){
   if(transfers.has(cid))return false;
   const job={cid,file,xhr:null,media:null,discarded:false};
   transfers.set(cid,job);
   const card=document.createElement('section');card.className='pj-transfer';
   const title=document.createElement('strong');title.textContent=name+' · '+file.name;
   const status=document.createElement('span');status.setAttribute('role','status');
   const progress=document.createElement('progress');progress.max=100;
   const cancel=document.createElement('button'), retry=document.createElement('button');
   cancel.type=retry.type='button';retry.textContent='फिर भेजें';cancel.textContent='रद्द करें';
   card.append(title,status,progress,cancel,retry);by('chatTransfers').append(card);
   function remove(){transfers.delete(cid);card.remove();}
   cancel.onclick=()=>{job.discarded=true;job.xhr?.abort();remove();};
   async function run(){
     retry.hidden=true;cancel.disabled=false;progress.hidden=false;progress.removeAttribute('value');
     try{
       if(!job.media){
         status.textContent='अपलोड शुरू हो रहा है…';
         job.media=await upload(job,p=>{
           if(p===null){progress.removeAttribute('value');status.textContent='अपलोड हो रहा है…';}
           else{progress.value=p;status.textContent=p===100?'100% · सर्वर पर सेव हो रहा है…':'अपलोड '+p+'%';}
         });
       }
       if(job.discarded)return;
       job.xhr=null;cancel.disabled=true;status.textContent='मैसेज भेजा जा रहा है…';progress.value=100;
       await publish(job.media);
     }catch(error){
       if(job.discarded)return;
       job.xhr=null;status.textContent=error.message||'भेजना विफल हुआ।';progress.hidden=true;
       cancel.disabled=false;retry.hidden=false;return;
     }
     remove();onDone?.();
   }
   retry.onclick=run;run();return true;
 }
 return {videoHTML,keepVideos,formatSize,startTransfer,busy:cid=>transfers.has(cid)};
})();

</script>
<script type="module">
import{initializeApp}from"https://www.gstatic.com/firebasejs/12.19.0/firebase-app.js";
import{getAuth,signInWithCustomToken}from"https://www.gstatic.com/firebasejs/12.19.0/firebase-auth.js";
import{getFirestore,collection,doc,addDoc,setDoc,getDoc,getDocFromServer,getDocs,startAfter,updateDoc,deleteDoc,query,orderBy,onSnapshot,serverTimestamp,limit,where,Timestamp,writeBatch}from"https://www.gstatic.com/firebasejs/12.19.0/firebase-firestore.js";

const firebaseConfig={
 apiKey: "AIzaSyClvEv5P_Y6G0Ed_OAvEmmp3J4XUzjS3hY",
 authDomain:"pjmc-live-chat.firebaseapp.com",
 projectId:"pjmc-live-chat",
 storageBucket:"pjmc-live-chat.firebasestorage.app",
 messagingSenderId:"546258760061",
 appId:"1:546258760061:web:6e06c823534dde98721c14"
};

const fb=initializeApp(firebaseConfig),auth=getAuth(fb),db=getFirestore(fb);
const $=id=>document.getElementById(id);
function updateUsableViewport(){const h=window.visualViewport?.height||window.innerHeight;if(Number.isFinite(h)&&h>0)document.documentElement.style.setProperty('--pjmc-usable-height',Math.round(h)+'px');}
updateUsableViewport();window.addEventListener('resize',updateUsableViewport,{passive:true});window.visualViewport?.addEventListener('resize',updateUsableViewport,{passive:true});
const appBox=$("app"),list=$("list"),search=$("search"),welcome=$("welcome"),header=$("header"),
 messages=$("messages"),typing=$("typing"),composer=$("composer"),input=$("input"),send=$("send"),emojiBtn=$("emojiBtn"),emojiPicker=$("emojiPicker"),micBtn=$("micBtn"),recordingBar=$("recordingBar"),recordingTime=$("recordingTime"),recordingStop=$("recordingStop"),
 back=$("back"),headerMenuBtn=$("headerMenuBtn"),overlay=$("overlay"),modalText=$("modalText"),cancel=$("cancel"),request=$("request"),toastBox=$("toast"),announcementBtn=$("announcementBtn"),announcementBadge=$("announcementBadge"),announcementOverlay=$("announcementOverlay"),announcementClose=$("announcementClose"),announcementList=$("announcementList"),statusList=$("statusList"),addStatusBtn=$("addStatus"),statusComposer=$("statusComposer"),statusText=$("statusText"),statusFile=$("statusFile"),statusCancel=$("statusCancel"),statusSubmit=$("statusSubmit"),statusViewer=$("statusViewer"),svAvatar=$("svAvatar"),svName=$("svName"),svTime=$("svTime"),svClose=$("svClose"),svContent=$("svContent"),svCaption=$("svCaption"),svViews=$("svViews"),svViewList=$("svViewList"),svProgress=$("svProgress"),svPrev=$("svPrev"),svNext=$("svNext"),notifyBtn=$("notifyBtn"),notifyToggle=$("notifyToggle"),newMessageBar=$("newMessageBar"),privacyBtn=$("privacyBtn"),privacyOverlay=$("privacyOverlay"),privacyClose=$("privacyClose"),lastSeenToggle=$("lastSeenToggle"),attachBtn=$("attachBtn"),attachmentSheet=$("attachmentSheet"),fileInput=$("fileInput"),cameraInput=$("cameraInput"),filePreview=$("filePreview"),attachmentCancel=$("attachCancel"),messageActions=$("messageActions"),actionReply=$("actionReply"),actionReact=$("actionReact"),actionForward=$("actionForward"),actionDeleteMe=$("actionDeleteMe"),actionDeleteEveryone=$("actionDeleteEveryone"),actionCancel=$("actionCancel"),reactionPicker=$("reactionPicker"),forwardOverlay=$("forwardOverlay"),forwardClose=$("forwardClose"),forwardSearch=$("forwardSearch"),forwardList=$("forwardList"),clearActions=$("clearActions"),clearCancel=$("clearCancel"),clearConfirm=$("clearConfirm"),replyBar=$("replyBar"),replyTitle=$("replyTitle"),replyText=$("replyText"),replyCancel=$("replyCancel");

let me=null,activeStudent=null,activeConversationId=null;
let selectedFile=null,currentMessageForAction=null,replyTarget=null,currentClearAt=0;
const hiddenMessageKeys=new Set();
const actionStar=$("actionStar"),actionPin=$("actionPin"),actionEdit=$("actionEdit");
let stopMessages=null,stopTyping=null,stopReactions=null,stopPeerPresence=null,stopMyPresence=null;
let stopStatusApproved=null,stopStatusOwn=null;
const activity=new Map();
const typingPreviews=new Map();
let mainTab="chats",statusTabHistoryActive=false,profileHistoryActive=false,suppressChatPop=false,skipNextTabPop=false;
const statusData=new Map(),reactionData=new Map();
let seenStatusIds=new Set();
const seenStatusKey=()=>`pjmc_status_seen_${me?.uid||PJMC.myUid||"guest"}`;
let currentMessages=[];
let shareLastSeen=true,presenceTimer=null,ownPresenceLoaded=false;
let typingDebounceTimer=null;
let typingIdleTimer=null;
let typingLastText="";
let typingLifecycleBound=false;
let notificationsEnabled=localStorage.getItem('pjmc_notifications')==='1';
let initialActivityLoaded=false;
const activitySeenSignatures=new Map();
const activityUnsubs=[];
const peerActivityListeners=new Map();
let activityGeneration=0,activityStartupTimer=null;
let newMessageCount=0;
let mediaRecorder=null,recordingStream=null,recordingChunks=[],recordingTimer=null,recordingStartedAt=0;
let pushForegroundReady=false,announcementData=new Map(),announcementRead=new Set();

const uidFor=id=>"student_"+String(id);
const pairId=(a,b)=>[a,b].sort().join("__");
const adminConversationId=()=> "admin__"+PJMC.myUid;

function esc(v){return String(v??"").replaceAll("&","&amp;").replaceAll("<","&lt;").replaceAll(">","&gt;").replaceAll('"',"&quot;").replaceAll("'","&#039;")}
function renderLegacyText(v){const raw=String(v??'');let out='',last=0;const rx=/https?:\/\/[^\s<>"']+/gi;let m;while((m=rx.exec(raw))){const clean=m[0].replace(/[),.!?]+$/,'');if(!clean)continue;let domain='';try{domain=new URL(clean).hostname}catch(_){}out+=esc(raw.slice(last,m.index))+`<a href="${esc(clean)}" target="_blank" rel="noopener noreferrer">${esc(clean)}</a><div style="font-size:10px;color:#48617f">🔗 ${esc(domain)}</div>`;last=m.index+clean.length;}return out+esc(raw.slice(last));}
async function renderLegacyPinnedBar(cid=activeConversationId){let bar=document.getElementById('pjmcLegacyPinnedBar');if(!bar&&messages?.parentNode){bar=document.createElement('div');bar.id='pjmcLegacyPinnedBar';bar.style.cssText='display:none;padding:8px 12px;background:#fff4d6;border-bottom:1px solid #ead7a3;color:#213650;font-size:12px;cursor:pointer;max-height:60px;overflow:hidden';messages.parentNode.insertBefore(bar,messages);}if(!bar)return;if(!cid){bar.style.display='none';return;}try{const pinId=('pins_'+me.uid+'_'+cid).replace(/[^A-Za-z0-9_-]/g,'_');const snap=await getDoc(doc(db,'pjmc_chat_pins',pinId));const pins=snap.exists()&&Array.isArray(snap.data().pins)?snap.data().pins:[];if(!pins.length){bar.style.display='none';return;}bar.style.display='block';bar.textContent='📌 '+pins.map(x=>x.text||'Pinned message').join(' · ');bar.onclick=()=>{const item=pins.find(x=>x.id);const node=item&&document.getElementById('legacy-msg-'+item.id);node?.scrollIntoView({behavior:'smooth',block:'center'});};}catch(_){bar.style.display='none';}}
async function legacyToggleStar(){const m=currentMessageForAction;if(!m||!activeConversationId||!me)return;const key=('legacy_'+me.uid+'_'+activeConversationId+'_'+m.id).replace(/[^A-Za-z0-9_-]/g,'_');const ref=doc(db,'pjmc_starred',key);try{const snap=await getDoc(ref);if(snap.exists())await deleteDoc(ref);else await setDoc(ref,{uid:me.uid,scope:'legacy',cid:activeConversationId,messageId:m.id,text:String(m.text||m.fileName||'').slice(0,4000),senderName:m.senderName||'',createdAt:serverTimestamp(),originalCreatedAt:m.createdAt||null});messageActions.style.display='none';showToast(snap.exists()?'Starred से हटाया गया।':'Message starred हो गया।');}catch(e){showToast('Star action failed: '+e.message);}}
async function legacyTogglePin(){const m=currentMessageForAction;if(!m||!activeConversationId)return;try{const pinId=('pins_'+me.uid+'_'+activeConversationId).replace(/[^A-Za-z0-9_-]/g,'_'),ref=doc(db,'pjmc_chat_pins',pinId),snap=await getDoc(ref);const arr=snap.exists()&&Array.isArray(snap.data().pins)?snap.data().pins:[];let next;if(arr.some(x=>x.id===m.id))next=arr.filter(x=>x.id!==m.id);else{if(arr.length>=3)throw new Error('एक chat में अधिकतम 3 messages pin कर सकते हैं।');next=[...arr,{id:m.id,text:String(m.text||m.fileName||'Message').slice(0,250),senderName:m.senderName||'',createdAtMs:m.createdAt?.toMillis?.()||Date.now()}];}await setDoc(ref,{uid:me.uid,cid:activeConversationId,pins:next,updatedAt:serverTimestamp()},{merge:true});messageActions.style.display='none';await renderLegacyPinnedBar(activeConversationId);showToast(next.some(x=>x.id===m.id)?'Message pin हो गया।':'Pin हटा दिया गया।');}catch(e){showToast('Pin action failed: '+e.message);}}
async function legacyEditMessage(){const m=currentMessageForAction;if(!m||!me||m.senderUid!==me.uid){showToast('आप केवल अपना message edit कर सकते हैं।');return;}const created=m.createdAt?.toMillis?.()||0;if(!created||Date.now()-created>15*60*1000){showToast('Message केवल भेजने के 15 मिनट के अंदर edit हो सकता है।');return;}if(m.deletedForEveryone){showToast('Deleted message edit नहीं हो सकता।');return;}const value=prompt('Message edit करें',m.text||'');if(value===null)return;const text=value.trim();if(!text){showToast('खाली message save नहीं किया जा सकता।');return;}try{await updateDoc(doc(db,'conversations',activeConversationId,'messages',m.id),{text:text.slice(0,4000),edited:true,editedAt:serverTimestamp()});messageActions.style.display='none';showToast('Message edit हो गया।');}catch(e){showToast('Edit failed: '+e.message);}}

function time(ts){return ts?.toDate?ts.toDate().toLocaleTimeString([],{hour:"2-digit",minute:"2-digit"}):""}
function showToast(t){showToast.t&&clearTimeout(showToast.t);toastBox.textContent=t;toastBox.style.display="block";showToast.t=setTimeout(()=>toastBox.style.display="none",2600)}
function updateNotifyToggle(){notifyToggle?.classList.toggle('on',notificationsEnabled);notifyBtn&&(notifyBtn.textContent=notificationsEnabled?'🔔':'🔕');}
async function enableNotifications(){
 if(!('Notification' in window)){showToast('इस browser में notifications उपलब्ध नहीं हैं।');return false;}
 let p=Notification.permission;
 if(p==='denied'){showToast('Browser settings में notifications Allow करें।');return false;}
 if(p!=='granted') p=await Notification.requestPermission();
 notificationsEnabled=p==='granted';localStorage.setItem('pjmc_notifications',notificationsEnabled?'1':'0');updateNotifyToggle();
 if(notificationsEnabled)showToast('Notifications ON');
 return notificationsEnabled;
}

function pushUrlFor(cid){
 if(String(cid||'').startsWith('admin__')) return '/firebase/firebase_msg.php?cid='+encodeURIComponent(cid);
 return '/firebase/firebase_msg.php?cid='+encodeURIComponent(cid);
}
function notifyIncoming(title,body,cid){
 if(!notificationsEnabled || !('Notification' in window) || Notification.permission!=='granted') return;
 try{new Notification(title,{body,tag:'pjmc-'+cid});}catch(_){}
 try{const C=window.AudioContext||window.webkitAudioContext;if(C){const c=new C(),o=c.createOscillator(),g=c.createGain();o.frequency.value=880;g.gain.value=.035;o.connect(g);g.connect(c.destination);o.start();o.stop(c.currentTime+.08);}}catch(_){}
}
function showNewMessages(n=1){newMessageCount=Math.min(99,newMessageCount+n);if(newMessageBar){newMessageBar.textContent=`↓ ${newMessageCount} new message${newMessageCount>1?'s':''}`;newMessageBar.style.display='block';}}
function hideNewMessages(){newMessageCount=0;if(newMessageBar)newMessageBar.style.display='none';}
function isAtBottom(){return messages.scrollHeight-messages.scrollTop-messages.clientHeight<60;}
function markConversationSeen(cid){
 if(!me||!cid)return Promise.resolve();
 return setDoc(doc(db,'conversations',cid),{lastSeenByStudentAt:serverTimestamp(),lastSeenByStudentUid:me.uid},{merge:true}).catch(()=>{});
}
function activityUnread(cid,d){
 const updated=d?.updatedAt?.toMillis?.()||0;
 const seen=d?.lastSeenByStudentAt?.toMillis?.()||0;
 return !!d?.lastSenderUid && d.lastSenderUid!==me?.uid && updated>seen;
}
function handleActivityUpdate(cid,d){
 if(!d?.updatedAt)return;
 const sig=`${d.updatedAt?.toMillis?.()||0}|${d.lastSenderUid||''}|${d.lastMessage||''}`;
 const old=activitySeenSignatures.get(cid);
 activitySeenSignatures.set(cid,sig);
 const incoming=d.lastSenderUid && d.lastSenderUid!==me?.uid;
 const isNew=old!==undefined && old!==sig;
 if(isNew && incoming){
   const active=(activeConversationId===cid && document.visibilityState==='visible');
   if(active && isAtBottom()){
     markConversationSeen(cid);
     hideNewMessages();
   }else{
     showNewMessages(1);
     if(!pushForegroundReady) notifyIncoming(cid===adminConversationId()?'PJMC Admin':(PJMC.students.find(s=>uidFor(s.id)===d.lastSenderUid)?.student_name||'New message'),d.lastMessage||'New message',cid);
   }
 }
}


async function firebaseLogin(){
 const r=await fetch(PJMC.tokenEndpoint,{method:"GET",credentials:"same-origin",cache:"no-store"});
 const raw=await r.text();let data;
 try{data=JSON.parse(raw)}catch{throw new Error("Firebase token endpoint ने valid JSON नहीं दिया: "+raw.substring(0,250))}
 if(!data.success||!data.token)throw new Error(data.message||"Firebase login failed");
 const c=await signInWithCustomToken(auth,data.token);me=c.user;
 if(me.uid!==PJMC.myUid)throw new Error("Firebase UID और PHP Student ID match नहीं कर रहे।");
}


async function loadAnnouncements(){
 try{
  const snap=await getDocs(query(collection(db,'announcements'),orderBy('createdAt','desc'),limit(30)));
  announcementData.clear();
  const now=Date.now();
  snap.forEach(s=>{const d=s.data()||{};const exp=d.expiresAt?.toDate?.()?.getTime?.()||0;if(d.active!==false&&(!exp||exp>now))announcementData.set(s.id,{id:s.id,...d});});
  renderAnnouncements();
 }catch(e){console.warn('Announcement load',e);}
}
function renderAnnouncements(){
 const arr=[...announcementData.values()].sort((a,b)=>(b.createdAt?.toMillis?.()||0)-(a.createdAt?.toMillis?.()||0));
 const unread=arr.filter(a=>!announcementRead.has(a.id)).length;
 if(announcementBadge){announcementBadge.textContent=String(unread);announcementBadge.style.display=unread?'grid':'none';}
 if(!announcementList)return;
 if(!arr.length){announcementList.innerHTML='<div class="empty">अभी कोई announcement नहीं है।</div>';return;}
 announcementList.innerHTML=arr.map(a=>{const when=a.createdAt?.toDate? a.createdAt.toDate().toLocaleString('en-IN',{day:'2-digit',month:'short',hour:'2-digit',minute:'2-digit'}):'';return `<div class="announcement-card ${a.pinned?'pinned':''}" data-ann-id="${esc(a.id)}"><div class="announcement-title">${esc(a.title||'Announcement')}${a.pinned?'<span class="announcement-new">PINNED</span>':''}</div><div class="announcement-body">${esc(a.body||'')}</div><div class="announcement-meta">${esc(when)}</div></div>`}).join('');
}
async function openAnnouncements(){
 announcementOverlay.style.display='flex';
 [...announcementData.keys()].forEach(async id=>{announcementRead.add(id);try{await setDoc(doc(db,'announcement_reads',id+'__'+me.uid),{announcementId:id,uid:me.uid,readAt:serverTimestamp()},{merge:true});}catch(_){}});
 renderAnnouncements();
}
let stopAnnouncements=null;

/* =========================================================
   ONLINE / LAST SEEN - STUDENT SIDE
   ========================================================= */

/*
 * Heartbeat हर 25 सेकंड चलता है।
 * 65 सेकंड से ज्यादा पुराना heartbeat हो तो online नहीं माना जाएगा।
 */
const PRESENCE_HEARTBEAT_MS=25000;
const PRESENCE_STALE_MS=65000;

let presenceEventsBound=false;

function formatPresenceTime(ts){
 if(!ts?.toDate) return '';

 return ts.toDate().toLocaleString('en-IN',{
  day:'2-digit',
  month:'short',
  hour:'2-digit',
  minute:'2-digit'
 });
}

function presenceText(v){

 if(!v){
  return 'Last seen unavailable';
 }

 /*
  * Target ने Last Seen/Online बंद किया है।
  * यह check client-side भी है ताकि stale UI न दिखे।
  */
 if(v.shareLastSeen===false){
  return 'Last seen hidden';
 }

 const lastActiveMs=v.lastActive?.toMillis?.()||0;

 /*
  * केवल fresh heartbeat होने पर ही online दिखाओ।
  * Browser close/background होने के बाद old online state
  * अनंत समय तक नहीं दिखेगी।
  */
 const fresh=
  !!lastActiveMs &&
  (Date.now()-lastActiveMs)<=PRESENCE_STALE_MS;

 if(v.online===true && fresh){
  return 'online';
 }

 const ts=v.lastSeen||v.lastActive;

 if(ts?.toDate){
  return 'last seen '+formatPresenceTime(ts);
 }

 return 'offline';
}

function setPresenceToggle(){

 if(!lastSeenToggle)return;

 lastSeenToggle.classList.toggle(
  'on',
  !!shareLastSeen
 );
}

async function loadOwnPresence(){

 try{

  const s=await getDoc(
   doc(db,'presence',me.uid)
  );

  if(s.exists()){
   shareLastSeen=
    s.data().shareLastSeen!==false;
  }

 }catch(_){}

 ownPresenceLoaded=true;

 setPresenceToggle();

 /*
  * Page अभी visible है तो online करें।
  * Hidden/background state में online नहीं लिखेंगे।
  */
 await writeOwnPresence(
  document.visibilityState==='visible'
 );
}

async function writeOwnPresence(online){

 if(!me)return;

 const ref=doc(
  db,
  'presence',
  me.uid
 );

 const isOnline=
  !!online &&
  document.visibilityState==='visible';

 try{

  await setDoc(
   ref,
   {
    uid:me.uid,
    ownerUid:me.uid,
    online:isOnline,
    shareLastSeen:!!shareLastSeen,
    lastActive:serverTimestamp(),

    /*
     * Offline होते समय lastSeen update होगा।
     * Online heartbeat में पुराना lastSeen preserve रहेगा।
     */
    ...(isOnline
      ? {}
      : {
         lastSeen:serverTimestamp()
        })
   },
   {merge:true}
  );

 }catch(e){

  console.warn(
   'Presence write failed',
   e
  );
 }
}

function startOwnPresence(){

 if(!me)return;

 /*
  * केवल एक heartbeat timer।
  */
 if(!presenceTimer){

  presenceTimer=setInterval(
   ()=>{

    if(
     document.visibilityState==='visible'
    ){
     writeOwnPresence(true);
    }

   },
   PRESENCE_HEARTBEAT_MS
  );
 }

 /*
  * Event listeners केवल एक बार bind होंगे।
  * इससे page navigation/re-render पर duplicate listeners नहीं बनेंगे।
  */
 if(!presenceEventsBound){

  document.addEventListener(
   'visibilitychange',
   onVisibilityPresence,
   {passive:true}
  );

  window.addEventListener(
   'pagehide',
   onPageHidePresence,
   {passive:true}
  );

  window.addEventListener(
   'pageshow',
   onPageShowPresence,
   {passive:true}
  );

  presenceEventsBound=true;
 }

 writeOwnPresence(
  document.visibilityState==='visible'
 );
}

function onVisibilityPresence(){

 writeOwnPresence(
  document.visibilityState==='visible'
 );
}

function onPageHidePresence(){

 /*
  * pagehide पर तुरंत offline mark करने की कोशिश।
  * Firestore write browser बंद होने पर हमेशा guarantee नहीं होता,
  * इसलिए stale-heartbeat protection भी मौजूद है।
  */
 writeOwnPresence(false);
}

function onPageShowPresence(){

 if(
  document.visibilityState==='visible'
 ){
  writeOwnPresence(true);
 }
}

async function saveShareLastSeen(v){

 shareLastSeen=!!v;

 setPresenceToggle();

 /*
  * Privacy OFF होने पर भी अपना presence document update होगा।
  * दूसरे students को Firestore rules के कारण access नहीं मिलेगा।
  */
 await writeOwnPresence(
  document.visibilityState==='visible'
 );

 if(
  activeStudent &&
  activeConversationId &&
  !activeConversationId.startsWith('admin__')
 ){
  startPeerPresence(activeStudent);
 }

 showToast(
  shareLastSeen
   ? 'Last Seen & Online ON'
   : 'Last Seen & Online OFF'
 );
}

function startPeerPresence(student){

 stopPeerPresence?.();
 stopPeerPresence=null;

 if(
  !student ||
  !me
 ){
  return;
 }

 /*
  * अपनी privacy OFF है तो दूसरे student का
  * Online/Last Seen भी hide रहेगा।
  */
 if(!shareLastSeen){

  $('hsub').textContent=
   'Last seen hidden';

  return;
 }

 const uid=uidFor(student.id);

 stopPeerPresence=onSnapshot(
  doc(
   db,
   'presence',
   uid
  ),

  snap=>{

   if(!snap.exists()){

    $('hsub').textContent=
     'Last seen unavailable';

    return;
   }

   const data=snap.data()||{};

   /*
    * Target ने privacy OFF किया है।
    */
   if(data.shareLastSeen===false){

    $('hsub').textContent=
     'Last seen hidden';

    return;
   }

   $('hsub').textContent=
    presenceText(data);

  },

  ()=>{

   $('hsub').textContent=
    'Last seen unavailable';

  }
 );
}

function stopPresenceWatchers(){

 stopPeerPresence?.();
 stopPeerPresence=null;
}
async function markIncomingDeliveredSeen(cid,msgs,markSeenNow){
 const updates=[];
 for(const m of msgs){
  if(m.senderUid===me.uid)continue;
  const ref=doc(db,'conversations',cid,'messages',m.id);
  const patch={};
  if(m.delivered!==true){patch.delivered=true;patch.deliveredAt=serverTimestamp();}
  if(markSeenNow&&m.seen!==true){patch.seen=true;patch.seenAt=serverTimestamp();}
  if(Object.keys(patch).length) updates.push(updateDoc(ref,patch).catch(()=>{}));
 }
 if(updates.length)await Promise.all(updates);
}

function statusExpired(item){
 const ms=item.expiresAt?.toMillis?.();
 return ms ? ms<=Date.now() : false;
}
function loadSeenStatusIds(){
 try{
   const raw=localStorage.getItem(seenStatusKey());
   if(!raw){seenStatusIds=new Set();return;}
   const parsed=JSON.parse(raw);
   seenStatusIds=new Set(Array.isArray(parsed)?parsed:[]);
 }catch(_){seenStatusIds=new Set();}
}
function saveSeenStatusIds(){
 try{
   localStorage.setItem(seenStatusKey(),JSON.stringify([...seenStatusIds].slice(-500)));
 }catch(_){}
}
function markStatusSeen(statusId){
 if(!statusId)return;
 seenStatusIds.add(statusId);
 saveSeenStatusIds();
}
function ownerStatuses(ownerUid){
 return [...statusData.values()]
  .filter(x=>x.ownerUid===ownerUid && !statusExpired(x) && (x.__public || ownerUid===me?.uid))
  .sort((a,b)=>(a.createdAt?.toMillis?.()||0)-(b.createdAt?.toMillis?.()||0));
}
function ownerHasUnseen(ownerUid){
 return ownerStatuses(ownerUid).some(s=>!seenStatusIds.has(s.id));
}
function latestStatusForOwner(ownerUid){
 const seq=ownerStatuses(ownerUid); return seq.length?seq[seq.length-1]:null;
}
let storyExpiryTimer=0;
function renderStatuses(){
 const all=[...statusData.values()].filter(x=>!statusExpired(x) && (x.__public || x.status==='approved' || x.ownerUid===me?.uid));
 const nextExpiry=Math.min(...all.map(s=>s.expiresAt?.toMillis?.()||Infinity));clearTimeout(storyExpiryTimer);
 if(Number.isFinite(nextExpiry))storyExpiryTimer=setTimeout(renderStatuses,Math.min(2147483646,Math.max(50,nextExpiry-Date.now()+40)));
 const owners=new Map();
 for(const x of all){
  const old=owners.get(x.ownerUid), tm=x.createdAt?.toMillis?.()||0, ot=old?.createdAt?.toMillis?.()||0;
  if(!old||tm>ot)owners.set(x.ownerUid,x);
 }
 const arr=[...owners.values()].sort((a,b)=>{
  if(a.ownerUid===me?.uid)return -1; if(b.ownerUid===me?.uid)return 1;
  const au=ownerHasUnseen(a.ownerUid),bu=ownerHasUnseen(b.ownerUid);
  if(au!==bu)return au?-1:1;
  return (b.createdAt?.toMillis?.()||0)-(a.createdAt?.toMillis?.()||0);
 });
 statusList.innerHTML='';
 const ns=document.getElementById('navStatusCount');if(ns){ns.textContent=String(all.length>99?'99+':all.length);ns.style.display=all.length?'grid':'none';}
 if(!arr.length){statusList.innerHTML='<div class="status-empty">कोई status नहीं है।</div>';return;}
 for(const s of arr){
  const wrap=document.createElement('button');wrap.type='button';wrap.className='status-item';
  const pending=s.status==='pending', rejected=s.status==='rejected', isOwner=s.ownerUid===me?.uid;
  const seenAll=!ownerHasUnseen(s.ownerUid), ringClass=pending?'pending':(rejected?'rejected':(seenAll?'seen':''));
  const photo=s.ownerPhotoUrl||'../assets/images/default-usermsg.png';
  const count=ownerStatuses(s.ownerUid).length;
  const label=isOwner?'मेरा स्टेटस':(s.ownerName||'Student');
  wrap.innerHTML=`<div class="status-ring ${ringClass}"><img src="${esc(photo)}" alt=""></div><div class="status-name">${esc(label)}<small>${pending?'मंज़ूरी का इंतज़ार':rejected?'अस्वीकृत':(count>1?count+' अपडेट · ':'')+(seenAll?'देखा गया':'नया अपडेट')}</small></div>`;
  wrap.title=count>1?`${count} statuses`:'Status';
  wrap.onclick=()=>openStatusSequence(s.ownerUid,isOwner?s:null);
  statusList.appendChild(wrap);
 }
}
function startStatusListeners(){
 stopStatusApproved?.(); stopStatusOwn?.();
 const publicQ=query(collection(db,'status_public'),orderBy('createdAt','desc'),limit(100));
 const ownQ=query(collection(db,'statuses'),where('ownerUid','==',PJMC.myUid));
 stopStatusApproved=onSnapshot(publicQ,snap=>{
  for(const [id,v] of statusData){if(v.__public)statusData.delete(id);}
  snap.forEach(d=>{const existing=statusData.get(d.id);statusData.set(d.id,{...existing,id:d.id,__public:true,...d.data()});});
  renderStatuses();
 },e=>{console.warn('Public status load failed:',e);showToast('दूसरे students का status load नहीं हुआ: '+e.message);});
 stopStatusOwn=onSnapshot(ownQ,snap=>{
  for(const [id,v] of statusData){if(!v.__public&&v.ownerUid===PJMC.myUid)statusData.delete(id);}
  snap.forEach(d=>{const existing=statusData.get(d.id);statusData.set(d.id,{...existing,id:d.id,...d.data(),__public:!!existing?.__public});});
  renderStatuses();
 },e=>console.warn('Own status load failed:',e));
}
async function recordStatusView(s){
 if(!me||!s.__public||s.ownerUid===me.uid)return;
 markStatusSeen(s.id); renderStatuses();
 try{
  const viewer=doc(db,'status_public',s.id,'views',me.uid);
  await setDoc(viewer,{viewerUid:me.uid,viewerStudentId:String(PJMC.myStudentId),viewerName:PJMC.myName,viewerPhotoUrl:(PJMC.students.find(x=>String(x.id)===String(PJMC.myStudentId))?.photo_url||'../assets/images/default-usermsg.png'),viewedAt:serverTimestamp()},{merge:true});
 }catch(e){console.warn('Status view save failed:',e);}
}
async function loadStatusViewers(s){
 if(!me||s.ownerUid!==me.uid)return;
 if(!s.__public){svViews.style.display='block';svViews.textContent='👁 यह status अभी public नहीं है';svViewList.style.display='none';return;}
 svViews.style.display='block';svViews.textContent='👁 Loading viewers...';svViewList.style.display='none';
 try{
  const snap=await getDocs(query(collection(db,'status_public',s.id,'views'),orderBy('viewedAt','desc')));
  if(statusSequence[statusIndex]?.id!==s.id || !storyPaused.has('viewers'))return;
  const rows=[];snap.forEach(d=>rows.push(d.data()));
  svViews.textContent='👁 '+rows.length+' viewer'+(rows.length===1?'':'s');svViewList.innerHTML='';
  if(!rows.length)svViewList.innerHTML='<div style="padding:8px 0;color:#888;font-size:12px">अभी किसी ने यह status नहीं देखा।</div>';
  for(const r of rows){const row=document.createElement('div');row.className='status-view-row';row.innerHTML='<img src="'+esc(r.viewerPhotoUrl||'../assets/images/default-usermsg.png')+'" alt=""><div class="status-view-name">'+esc(r.viewerName||'Student')+'</div><div class="status-view-time">'+time(r.viewedAt)+'</div>';svViewList.appendChild(row);}
  svViewList.style.display='block';
 }catch(e){if(statusSequence[statusIndex]?.id!==s.id)return;svViews.textContent='👁 Viewers load नहीं हुए';showToast('Viewers load failed: '+e.message);}
}
let statusSequence=[],statusIndex=-1,statusTimerDuration=8000,statusVideo=null;
let statusHistoryActive=false;
let chatHistoryActive=false;
function ensureMessageListHistory(){
 try{history.replaceState({pjmcMsgList:true},'',location.href);}catch(_){}
}
function enterChatHistory(cid){
 if(chatHistoryActive)return;
 try{history.pushState({pjmcChat:true,cid:String(cid||'')},'',location.href);chatHistoryActive=true;}catch(_){}
}
function enterStatusHistory(){
 if(statusHistoryActive)return;
 try{history.pushState({pjmcStatusViewer:true},'',location.href);statusHistoryActive=true;}catch(_){}
}
let storyPaused=new Set(),storyElapsed=0,storyLast=0,storyFrame=0,storyPlayerSeq=0,storyMuted=false;
function clearStatusPlayback(){
 storyPlayerSeq++;cancelAnimationFrame(storyFrame);storyPaused.clear();storyElapsed=0;storyLast=0;
 if(statusVideo){statusVideo.onended=statusVideo.onerror=statusVideo.onloadedmetadata=null;statusVideo.pause();statusVideo.removeAttribute('src');statusVideo.load();statusVideo=null;}
}
function storyPause(reason,yes){
 if(yes)storyPaused.add(reason);else storyPaused.delete(reason);
 const stopped=storyPaused.size>0;storyLast=performance.now();
 $('svPause').textContent=stopped?'▶':'Ⅱ';$('svPause').setAttribute('aria-label',stopped?'स्टेटस चलाएँ':'स्टेटस रोकें');
 if(statusVideo){const v=statusVideo;if(stopped)v.pause();else if(v.paused)v.play().catch(()=>{if(v===statusVideo && !storyPaused.size){storyPaused.add('manual');$('svPause').textContent='▶';}});}
}
function buildStatusProgress(){
 svProgress.replaceChildren();
 statusSequence.forEach((_,i)=>{const seg=document.createElement('div'),fill=document.createElement('div');seg.className='sv-progress-seg';fill.className='sv-progress-fill';fill.style.width=i<statusIndex?'100%':'0';seg.append(fill);svProgress.append(seg);});
}
function runStoryClock(){
 const expiry=statusSequence[statusIndex]?.expiresAt?.toMillis?.(),seq=storyPlayerSeq,fill=svProgress.children[statusIndex]?.firstElementChild;storyLast=performance.now();
 const tick=now=>{
   if(seq!==storyPlayerSeq||!fill)return;if(expiry && Date.now()>=expiry){closeStatusViewer();renderStatuses();return;}
   if(!storyPaused.size)storyElapsed+=now-storyLast;storyLast=now;
   const d=statusVideo?.duration,p=statusVideo?(statusVideo.currentTime/(Number.isFinite(d)&&d>0?d:30)):storyElapsed/statusTimerDuration;
   fill.style.width=(100*Math.min(1,p||0))+'%';
   if(!storyPaused.size && ((!statusVideo && p>=1) || (statusVideo && statusVideo.currentTime>=30))){moveStatus(1);return;}
   storyFrame=requestAnimationFrame(tick);
 };storyFrame=requestAnimationFrame(tick);
}
function finishStatusSequence(){clearStatusPlayback();statusViewer.style.display='none';svContent.replaceChildren();statusSequence=[];statusIndex=-1;}
function moveStatus(delta){if(!statusSequence.length)return;const next=statusIndex+delta;if(next>=statusSequence.length){closeStatusViewer();return;}showStatusAt(Math.max(0,next));}
function appendStoryLink(s){
 const raw=(s.text||s.caption||'').match(/https?:\/\/[^\s<>"']+/iu)?.[0];if(!raw)return;
 try{const u=new URL(raw);if(!['http:','https:'].includes(u.protocol))return;
   const a=document.createElement('a');a.href=u.href;a.rel='noopener noreferrer';a.target='_blank';a.className='story-link';a.textContent='↗ '+u.hostname;svCaption.style.display='block';svCaption.append(a);
 }catch(_){}
}
function showStatusAt(index){
 if(index<0||index>=statusSequence.length)return;
 clearStatusPlayback();statusIndex=index;const s=statusSequence[index],owner=s.ownerUid===me?.uid;
 if(statusExpired(s)){closeStatusViewer();renderStatuses();return;}
 const seq=storyPlayerSeq;
 svAvatar.src=s.ownerPhotoUrl||adminContact.photo_url;svName.textContent=owner?'मेरा स्टेटस':(s.ownerName||'छात्र');
 svTime.textContent=[time(s.createdAt),owner&&!s.__public?(s.status==='rejected'?'अस्वीकृत':'मंज़ूरी का इंतज़ार'):''].filter(Boolean).join(' · ');
 svContent.replaceChildren();svCaption.replaceChildren();svCaption.style.display=svViews.style.display=svViewList.style.display='none';svViewList.replaceChildren();
 $('svPause').textContent='Ⅱ';$('svPause').setAttribute('aria-label','स्टेटस रोकें');$('svMute').hidden=s.type!=='video';
 $('storyReplyBar').hidden=owner||!s.__public;$('storyReplyText').value='';$('storyReplyNote').textContent='';$('storyReplyBar').querySelectorAll('button').forEach(b=>b.disabled=false);
 const ready=()=>{if(seq===storyPlayerSeq && !owner && s.__public)void recordStatusView(s);};
 if(s.type==='text'){const t=document.createElement('div');t.className='status-text';t.textContent=s.text||'';svContent.append(t);ready();}
 else if(s.type==='video' && s.mediaUrl){
   const v=document.createElement('video');statusVideo=v;v.playsInline=true;v.muted=storyMuted;
   $('svMute').textContent=storyMuted?'🔇':'🔊';v.onplaying=()=>{v.onplaying=null;ready();};
   v.onended=()=>{if(seq===storyPlayerSeq)moveStatus(1);};v.onerror=()=>{if(seq===storyPlayerSeq){svCaption.textContent='वीडियो खुल नहीं पाया।';svCaption.style.display='block';}};
   svContent.append(v);v.src=s.mediaUrl;storyPause('manual',false);
 }else if(s.mediaUrl){
   const i=document.createElement('img');i.alt='स्टेटस फोटो';storyPaused.add('loading');
   i.onload=()=>{if(seq===storyPlayerSeq){storyPause('loading',false);ready();}};i.onerror=()=>{if(seq===storyPlayerSeq){storyPause('loading',false);i.alt='फोटो खुल नहीं पाई';}};
   svContent.append(i);i.src=s.mediaUrl;
 }
 if(s.caption){svCaption.textContent=s.caption;svCaption.style.display='block';}appendStoryLink(s);
 if(owner&&s.__public){svViews.style.display='block';svViews.textContent='किसने देखा';svViews.onclick=()=>{
   if(storyPaused.has('viewers')){svViewList.style.display='none';storyPause('viewers',false);}
   else{storyPause('viewers',true);loadStatusViewers(s);}
 };}
 buildStatusProgress();statusViewer.style.display='flex';statusTimerDuration=s.type==='text'?Math.min(25000,Math.max(8000,(s.text||'').length*80)):8000;
 if(document.hidden)storyPause('background',true);runStoryClock();
}
function openStatusSequence(ownerUid,startStatus=null){
 statusSequence=ownerStatuses(ownerUid);if(!statusSequence.length){showToast('अभी कोई सक्रिय स्टेटस नहीं है।');return;}
 enterStatusHistory();const idx=startStatus?statusSequence.findIndex(x=>x.id===startStatus.id):statusSequence.findIndex(x=>!seenStatusIds.has(x.id));
 showStatusAt(Math.max(0,idx));$('svClose').focus();
}
function openStatusViewer(s){openStatusSequence(s.ownerUid,s);}
let swallowStoryPop=false;
function closeStatusViewer(fromPop=false){finishStatusSequence();const back=statusHistoryActive&&!fromPop;statusHistoryActive=false;if(back){swallowStoryPop=true;history.back();}}
function storyModalBack(e){
 if(swallowStoryPop){swallowStoryPop=false;e.stopImmediatePropagation();return;}
 if(imageEditor.style.display==='flex')return;
 if(history.state?.pjmcStoryDraft && suppressChatPop){suppressChatPop=false;e.stopImmediatePropagation();return;}
 if(statusComposer.style.display==='flex'){e.stopImmediatePropagation();closeStoryComposer(true);return;}
 if(statusViewer.style.display==='flex'){e.stopImmediatePropagation();closeStatusViewer(true);return;}
}
window.addEventListener('popstate',storyModalBack,true);
svClose.onclick=()=>closeStatusViewer();svPrev.onclick=()=>moveStatus(-1);svNext.onclick=()=>moveStatus(1);
statusViewer.onclick=e=>{if(e.target===statusViewer)closeStatusViewer();};
$('svPause').onclick=()=>storyPause('manual',!storyPaused.has('manual'));
$('svMute').onclick=()=>{storyMuted=!storyMuted;if(statusVideo)statusVideo.muted=storyMuted;$('svMute').textContent=storyMuted?'🔇':'🔊';};
document.addEventListener('visibilitychange',()=>{if(statusViewer.style.display==='flex')storyPause('background',document.hidden);if(!document.hidden&&statusTabScreen.style.display==='flex')renderStatuses();});
const statusCard=$('statusViewerCard');let hold=null,storyGesture=null,skipStoryTap=false;
statusCard.addEventListener('pointerdown',e=>{
 if(!e.target.closest('.status-nav,#svContent')||storyGesture)return;
 skipStoryTap=false;storyGesture={id:e.pointerId,x:e.clientX,y:e.clientY,held:false};e.target.setPointerCapture(e.pointerId);
 hold=setTimeout(()=>{if(storyGesture){storyGesture.held=true;storyPause('hold',true);}},240);
});
function endStoryGesture(e){
 if(!storyGesture||e.pointerId!==storyGesture.id)return;clearTimeout(hold);const g=storyGesture;storyGesture=null;
 const dx=e.clientX-g.x,swipe=e.type==='pointerup'&&Math.abs(dx)>60&&Math.abs(dx)>Math.abs(e.clientY-g.y);
 skipStoryTap=g.held||swipe;if(g.held)storyPause('hold',false);if(swipe)moveStatus(dx<0?1:-1);
}
for(const type of ['pointerup','pointercancel','lostpointercapture'])statusCard.addEventListener(type,endStoryGesture);
statusCard.addEventListener('click',e=>{if(skipStoryTap&&e.target.closest('.status-nav,#svContent')){skipStoryTap=false;e.stopImmediatePropagation();}},true);
window.addEventListener('keydown',e=>{
 if(imageEditor.style.display==='flex')return;
 if(history.state?.pjmcStoryDraft && suppressChatPop){suppressChatPop=false;e.stopImmediatePropagation();return;}
 if(chatSettings.style.display==='flex' && e.key==='Escape'){closeChatSettings();return;}
 if(statusComposer.style.display==='flex'&&e.key==='Escape'){e.preventDefault();closeStoryComposer();return;}
 if(statusViewer.style.display!=='flex')return;
 if(e.key==='Escape'){closeStatusViewer();return;}if(e.target.matches('input,textarea'))return;
 if(e.key==='ArrowLeft'||e.key==='ArrowRight'){e.preventDefault();moveStatus(e.key==='ArrowLeft'?-1:1);}
});
$('storyReplyText').onfocus=()=>storyPause('reply',true);$('storyReplyText').onblur=()=>storyPause('reply',false);
const replyingTo=new Set();
async function replyToStory(text){
 const s=statusSequence[statusIndex],seq=storyPlayerSeq;if(!text || !s?.__public || statusExpired(s) || !me || s.ownerUid===me.uid || replyingTo.has(s.id))return;
 const uid=s.ownerUid,cid=pairId(uid,me.uid);replyingTo.add(s.id);storyPause('send',true);
 $('storyReplyBar').querySelectorAll('button').forEach(b=>b.disabled=true);
 try{
   const a=await getDocFromServer(doc(db,'approvals',cid)),p=a.data();if(p?.status!=='approved'||((p.studentA||p.studentB)&&pairId(p.studentA,p.studentB)!==cid)||(p.conversationId && p.conversationId!==cid))throw new Error('जवाब भेजने के लिए इस छात्र से चैट अप्रूव होनी चाहिए।');
   if(seq!==storyPlayerSeq)return;
   const ref=doc(collection(db,'conversations',cid,'messages'));
   await publishDirect({cid,uid,isAdmin:false},ref,'स्टेटस का जवाब · '+text,null,null);
   if(seq===storyPlayerSeq){$('storyReplyText').value='';$('storyReplyNote').textContent='निजी चैट में भेजा गया।';}
 }catch(e){if(seq===storyPlayerSeq)$('storyReplyNote').textContent=e.message||'जवाब नहीं भेजा गया।';}
 finally{replyingTo.delete(s.id);if(seq===storyPlayerSeq){storyPause('send',false);$('storyReplyBar').querySelectorAll('button').forEach(b=>b.disabled=false);}}
}
$('storyReplyBar').onsubmit=e=>{e.preventDefault();replyToStory($('storyReplyText').value.trim());};
$('storyReplyEmojis').onclick=e=>{const b=e.target.closest('[data-emoji]');if(b)replyToStory(b.dataset.emoji);};

// A voice card uses the existing video status format, including its moderation path.
const recordedStories=new WeakSet();
let voiceSession=null;
function voiceSupported(){
 return navigator.mediaDevices?.getUserMedia && HTMLCanvasElement.prototype.captureStream && window.MediaRecorder?.isTypeSupported &&
   ['video/webm;codecs=vp8,opus','video/mp4','video/webm'].some(t=>MediaRecorder.isTypeSupported(t));
}
function cancelVoice(){
 const job=voiceSession;voiceSession=null;if(!job)return;clearInterval(job.timer);clearTimeout(job.stopTimer);
 if(job.recorder?.state==='recording'){job.recorder.onstop=null;job.recorder.stop();}
 job.stream?.getTracks().forEach(t=>t.stop());job.mic?.getTracks().forEach(t=>t.stop());
}
$('storyVoice').hidden=!voiceSupported();
$('storyVoice').onclick=async()=>{
 if(voiceSession||storyBusy||storyPreparing)return;
 const job={};voiceSession=job;storyFields();storyFeedbackText('माइक्रोफ़ोन की अनुमति दें…');
 try{
   const mic=await navigator.mediaDevices.getUserMedia({audio:true});if(job!==voiceSession){mic.getTracks().forEach(t=>t.stop());return;}job.mic=mic;
   const canvas=document.createElement('canvas');canvas.width=480;canvas.height=640;const c=canvas.getContext('2d'),start=Date.now();
   function paint(){const secs=Math.min(30,Math.floor((Date.now()-start)/1000));
     const g=c.createLinearGradient(0,0,480,640);g.addColorStop(0,'#546f93');g.addColorStop(1,'#222d46');c.fillStyle=g;c.fillRect(0,0,480,640);
     c.textAlign='center';c.fillStyle='white';c.font='600 29px sans-serif';c.fillText('वॉइस स्टेटस',240,296);c.font='22px sans-serif';c.fillText('0:'+String(secs).padStart(2,'0'),240,349);
     storyFeedbackText('रिकॉर्डिंग · '+secs+' / 30 सेकंड');}
   paint();job.stream=canvas.captureStream(4);mic.getAudioTracks().forEach(t=>job.stream.addTrack(t));
   const mime=['video/webm;codecs=vp8,opus','video/mp4','video/webm'].find(t=>MediaRecorder.isTypeSupported(t));
   const r=new MediaRecorder(job.stream,{mimeType:mime,videoBitsPerSecond:180000});job.recorder=r;const chunks=[];
   r.ondataavailable=e=>{if(e.data.size)chunks.push(e.data);};
   r.onerror=()=>{if(job===voiceSession){cancelVoice();storyFields();storyFeedbackText('रिकॉर्डिंग पूरी नहीं हुई।');}};
   r.onstop=()=>{
     if(job!==voiceSession)return;
     cancelVoice();storyFields();
     if(!chunks.length){storyFeedbackText('आवाज़ रिकॉर्ड नहीं हुई।');return;}
     const mp4=r.mimeType.includes('mp4'),file=new File(chunks,'voice-status.'+(mp4?'mp4':'webm'),{type:mp4?'video/mp4':'video/webm'});
     recordedStories.add(file);if(setStoryMedia(file))storyFeedbackText('रिकॉर्डिंग सुनें और मंज़ूरी के लिए भेजें।');
   };
   r.start(250);job.timer=setInterval(paint,250);job.stopTimer=setTimeout(()=>{if(r.state==='recording')r.stop();},29700);storyFields();
 }catch(e){if(job===voiceSession){cancelVoice();storyFields();storyFeedbackText('रिकॉर्डिंग शुरू नहीं हुई। माइक्रोफ़ोन की अनुमति जाँचें।');}}
};
$('storyStopVoice').onclick=()=>{if(voiceSession?.recorder?.state==='recording')voiceSession.recorder.stop();};
window.addEventListener('pagehide',()=>{cancelVoice();if(statusComposer.style.display==='flex')storyFields();});
document.addEventListener('visibilitychange',()=>{if(!document.hidden || !voiceSession)return;if(voiceSession.recorder?.state==='recording'){voiceSession.recorder.stop();}else if(!voiceSession.recorder){cancelVoice();storyFields();}});

const storyPreview=$('storyPreview'),storyFeedback=$('storyFeedback'),storyProgress=$('storyProgress');
let storyMedia=null,storyURL='',storyTheme='plain',storyEpoch=0,storyDraft=null,storyBusy=false,storyPreparing=false,storyXHR=null;
const storyColors={plain:['#35425a','#192438'],blue:['#477fba','#27385f'],plum:['#975f91','#422e56'],green:['#38726e','#1d414b']};
function storyFeedbackText(msg){storyFeedback.textContent=msg;}
function releaseStoryPreview(){const v=storyPreview.querySelector('video');if(v){v.pause();v.removeAttribute('src');v.load();}storyPreview.replaceChildren();if(storyURL)URL.revokeObjectURL(storyURL);storyURL='';}
function storyFields(){
 const locked=storyBusy||storyPreparing||!!voiceSession;
 for(const el of document.querySelectorAll('#storyInputs button,#storyInputs input,#storyInputs textarea'))el.disabled=locked;
 statusSubmit.disabled=locked || (!storyMedia && !statusText.value.trim());
 $('storyStopVoice').hidden=!voiceSession?.recorder;$('storyStopUpload').hidden=!storyXHR;
 $('storyThemes').hidden=!!storyMedia;$('storyRemove').hidden=!storyMedia;$('storyEdit').hidden=!storyMedia?.type.startsWith('image/');
 statusText.maxLength=storyMedia?200:700;
 $('storyCount').textContent=statusText.value.length+' / '+statusText.maxLength;
 statusText.placeholder=storyMedia?'कैप्शन लिखें…':'अपना स्टेटस लिखें…';
}
function renderStoryPreview(){
 releaseStoryPreview();storyFields();const palette=storyColors[storyTheme];storyPreview.style.background='linear-gradient(135deg,'+palette.join(',')+')';
 if(storyMedia){
   storyURL=URL.createObjectURL(storyMedia);const video=storyMedia.type.startsWith('video/');
   const el=document.createElement(video?'video':'img');el.src=storyURL;if(video){el.playsInline=true;el.controls=true;}else el.alt='स्टेटस प्रीव्यू';storyPreview.append(el);
 }else{
   const t=document.createElement('div');t.className='story-type';t.textContent=statusText.value||'यहाँ आपका स्टेटस दिखेगा';
   t.style.fontSize=statusText.value.length>180?'15px':statusText.value.length>70?'20px':'26px';storyPreview.append(t);
 }
}
function setStoryMedia(file){
 if(file && statusText.value.length>200){storyFeedbackText('मीडिया जोड़ने से पहले कैप्शन को 200 अक्षरों तक छोटा करें।');return false;}
 storyMedia=file;storyDraft=null;renderStoryPreview();return true;
}
function closeStoryComposer(fromPop=false){
 
 ++storyEpoch;storyXHR?.abort();storyXHR=null;cancelVoice();storyPreparing=storyBusy=false;storyMedia=storyDraft=null;releaseStoryPreview();
 statusComposer.style.display='none';statusText.value=statusFile.value='';storyProgress.hidden=true;
 if(!fromPop && history.state?.pjmcStoryDraft){swallowStoryPop=true;history.back();}
}
function openStoryComposer(){
 if(!me){showToast('स्टेटस खोलने के लिए चैट कनेक्ट होने दें।');return;}
 if(statusComposer.style.display==='flex')return;
 ++storyEpoch;storyTheme='plain';storyMedia=storyDraft=null;statusText.value=statusFile.value='';statusComposer.style.display='flex';
 storyProgress.hidden=true;storyFeedbackText('एडमिन की मंज़ूरी के बाद स्टेटस दिखेगा।');renderStoryPreview();
 for(const b of $('storyThemes').querySelectorAll('button'))b.setAttribute('aria-pressed',String(b.dataset.theme==='plain'));
 history.pushState({pjmcStoryDraft:true},'',location.href);$('storyCancelTop').focus();
}
addStatusBtn.onclick=openStoryComposer;statusCancel.onclick=$('storyCancelTop').onclick=()=>closeStoryComposer();
function updateStoryText(){storyFields();if(!storyMedia){const t=storyPreview.querySelector('.story-type');if(t){t.textContent=statusText.value||'यहाँ आपका स्टेटस दिखेगा';t.style.fontSize=statusText.value.length>180?'15px':statusText.value.length>70?'20px':'26px';}}}
statusText.oninput=updateStoryText;
$('storyThemes').onclick=e=>{const b=e.target.closest('[data-theme]');if(!b)return;storyTheme=b.dataset.theme;storyDraft=null;renderStoryPreview();for(const n of $('storyThemes').querySelectorAll('button'))n.setAttribute('aria-pressed',String(n===b));};
$('storyPick').onclick=()=>{statusFile.value='';statusFile.click();};
$('storyCamera').onclick=()=>{$('storyCameraFile').value='';$('storyCameraFile').click();};
$('storyRemove').onclick=()=>{setStoryMedia(null);statusFile.value='';storyFeedbackText('मीडिया हटा दिया गया।');};
$('storyEdit').onclick=()=>{if(storyMedia?.type.startsWith('image/'))openImageEditor(storyMedia,{story:true,epoch:storyEpoch,name:'स्टेटस'});};
function canvasJPEG(canvas,name){return new Promise((ok,bad)=>canvas.toBlob(b=>b?ok(new File([b],name,{type:'image/jpeg'})):bad(new Error('फोटो तैयार नहीं हो पाई।')),'image/jpeg',.88));}
async function storyCollage(files){
 const canvas=document.createElement('canvas');canvas.width=900;canvas.height=1200;const ctx=canvas.getContext('2d');
 ctx.fillStyle='#edf2f9';ctx.fillRect(0,0,900,1200);
 const rows=Math.ceil(files.length/2);
 for(let i=0;i<files.length;i++){
   const img=await editorLoadImage(files[i]),row=Math.floor(i/2),cols=Math.min(2,files.length-row*2);
   const w=900/cols-8,h=1200/rows-8,scale=Math.max(w/img.width,h/img.height),sw=w/scale,sh=h/scale;
   ctx.drawImage(img,(img.width-sw)/2,(img.height-sh)/2,sw,sh,(i%2)*450+4,row*1200/rows+4,w,h);
 }
 return canvasJPEG(canvas,'status-collage.jpg');
}
async function storyPicked(files){
 if(!files.length || storyBusy || storyPreparing)return;
 const epoch=storyEpoch;
 storyPreparing=true;storyFields();
 try{
   if(files.length>6 || (files.length>1 && files.some(f=>!f.type.startsWith('image/'))))throw new Error('एक वीडियो या कोलाज के लिए अधिकतम छह फोटो चुनें।');
   for(const f of files){
     const image=f.type.startsWith('image/'),video=f.type.startsWith('video/');
     if(!image&&!video)throw new Error('फोटो या वीडियो चुनें।');
     if(f.size>(image?5:30)*1024*1024)throw new Error(image?'हर फोटो की सीमा 5 MB है।':'वीडियो की सीमा 30 MB है।');
   }
   const file=files.length>1?await storyCollage(files):files[0];if(epoch!==storyEpoch)return;
   if(setStoryMedia(file))storyFeedbackText(files.length>1?'कोलाज तैयार है।':file.type.startsWith('video/')?'वीडियो की सीमा 30 सेकंड है।':'फोटो पर टेक्स्ट या ड्रॉइंग जोड़ सकते हैं।');
 }catch(e){if(epoch===storyEpoch)storyFeedbackText(e.message);}
 finally{if(epoch===storyEpoch){storyPreparing=false;storyFields();}}
}
for(const input of [statusFile,$('storyCameraFile')])input.onchange=()=>storyPicked(Array.from(input.files||[]));
async function paintedStory(text){
 const canvas=document.createElement('canvas');canvas.width=900;canvas.height=1200;const c=canvas.getContext('2d'),g=c.createLinearGradient(0,0,900,1200);
 storyColors[storyTheme].forEach((v,i)=>g.addColorStop(i,v));c.fillStyle=g;c.fillRect(0,0,900,1200);
 const l={text,font:'sans-serif',size:68,wrap:770};let layout=textLayout(c,l);
 while(layout.h>1060 && l.size>12){l.size-=2;layout=textLayout(c,l);}
 if(layout.h>1060)throw new Error('इस डिज़ाइन के लिए कुछ खाली पंक्तियाँ हटाएँ।');
 c.fillStyle='white';c.textAlign='center';c.textBaseline='middle';
 layout.lines.forEach((t,i)=>c.fillText(t,450,(1200-layout.h)/2+(i+.5)*l.size*1.24));return canvasJPEG(canvas,'status-text.jpg');
}
function uploadStory(file,id){
 return new Promise((ok,bad)=>{
   const xhr=new XMLHttpRequest();storyXHR=xhr;xhr.open('POST','upload_status.php');xhr.timeout=180000;
   storyProgress.hidden=false;storyProgress.removeAttribute('value');storyFields();
   xhr.upload.onprogress=e=>{if(e.lengthComputable){storyProgress.value=100*e.loaded/e.total;storyFeedbackText('अपलोड '+Math.round(storyProgress.value)+'%');}};
   xhr.onerror=xhr.ontimeout=()=>bad(new Error('अपलोड पूरा नहीं हुआ। फिर कोशिश करें।'));
   xhr.onabort=()=>bad(new Error('अपलोड रद्द किया गया। ड्राफ़्ट तैयार है।'));
   xhr.onload=()=>{try{const d=JSON.parse(xhr.responseText);if(xhr.status<200||xhr.status>=300||!d.success||!d.url)throw new Error(d.message||'अपलोड नहीं हुआ।');ok(d);}catch(e){bad(new Error(e instanceof SyntaxError?'सर्वर से सही जवाब नहीं मिला।':e.message));}};
   const form=new FormData();form.append('file',file);form.append('status_id',id);xhr.send(form);
 });
}
$('storyStopUpload').onclick=()=>storyXHR?.abort();
statusSubmit.onclick=async()=>{
 const text=statusText.value.trim(),epoch=storyEpoch;if(!me||storyBusy||storyPreparing||voiceSession||(!text&&!storyMedia))return;
 if(!navigator.onLine){storyFeedbackText('कनेक्शन आने पर इसी ड्राफ़्ट को भेजें।');return;}
 storyBusy=true;storyFields();statusSubmit.textContent='भेज रहे हैं…';storyFeedbackText('स्टेटस तैयार हो रहा है…');
 try{
   const baked=!storyMedia && storyTheme!=='plain',key=baked?storyTheme+text:storyMedia;
   if(!storyDraft || storyDraft.key!==key)storyDraft={ref:doc(collection(db,'statuses')),key,upload:null};
   const draft=storyDraft,file=storyMedia || (baked?await paintedStory(text):null);
   if(file?.type.startsWith('video/') && !recordedStories.has(file) && !(await videoDurationOk(file)))throw new Error('वीडियो अधिकतम 30 सेकंड का होना चाहिए।');
   if(epoch!==storyEpoch)return;
   if(file && !draft.upload){draft.upload=await uploadStory(file,draft.ref.id);storyXHR=null;storyFields();}
   if(epoch!==storyEpoch)return;
   storyProgress.hidden=true;storyFeedbackText('मंज़ूरी के लिए भेज रहे हैं…');
   const type=file?(file.type.startsWith('video/')?'video':'image'):'text';
   await setDoc(draft.ref,{ownerUid:me.uid,ownerStudentId:String(PJMC.myStudentId),ownerName:PJMC.myName,ownerPhotoUrl:PJMC.students.find(s=>String(s.id)===String(PJMC.myStudentId))?.photo_url||adminContact.photo_url,
     type,text:type==='text'?text:'',caption:storyMedia?text:'',mediaUrl:draft.upload?.url||'',mediaPath:draft.upload?.path||'',status:'pending',createdAt:serverTimestamp(),expiresAt:Timestamp.fromMillis(Date.now()+86400000)});
   if(epoch!==storyEpoch)return;storyBusy=false;closeStoryComposer();showToast('स्टेटस एडमिन की मंज़ूरी के लिए भेजा गया।');
 }catch(e){if(epoch===storyEpoch)storyFeedbackText(e.message||'स्टेटस नहीं भेजा जा सका।');}
 finally{if(epoch===storyEpoch){storyBusy=false;storyXHR=null;storyProgress.hidden=true;storyFields();}statusSubmit.textContent='मंज़ूरी के लिए भेजें';}
};
function videoDurationOk(file){return new Promise(resolve=>{
 const v=document.createElement('video'),u=URL.createObjectURL(file);let done=false;
 function end(ok){if(done)return;done=true;clearTimeout(timer);v.onloadedmetadata=v.onerror=v.ontimeupdate=null;v.removeAttribute('src');v.load();URL.revokeObjectURL(u);resolve(ok);}
 const timer=setTimeout(()=>end(false),9000);v.preload='metadata';v.onloadedmetadata=()=>{if(Number.isFinite(v.duration))end(v.duration<=30.5);else{v.ontimeupdate=()=>{if(Number.isFinite(v.duration))end(v.duration<=30.5);};v.currentTime=1e7;}};v.onerror=()=>end(false);v.src=u;
});}

function isClass10Student(s){
 const c=String(s.class??'').trim().toLowerCase().replace(/\s+/g,'');
 return c==='10'||c==='10th'||c==='class10'||c==='class10th'||c==='10वीं'||c==='10वी';
}

function typingPreviewText(key,fallback=''){const t=typingPreviews.get(key);if(t&&t.isTyping&&Date.now()-Number(t.updatedMs||0)<TYPING_REMOTE_STALE_MS)return '✍️ '+(t.name||'Student')+' typing…';return String(fallback||'');}
// Dashboard visibility is device-local and scoped to the signed-in student.
const dashboardVisibilityKey='pjmc_dashboard_contacts_v1_'+PJMC.myUid;
function loadDashboardVisibility(){
 try{
  const data=JSON.parse(localStorage.getItem(dashboardVisibilityKey)||'{}');
  return {hidden:new Set(Array.isArray(data?.hidden)?data.hidden.map(String):[]),restored:new Set(Array.isArray(data?.restored)?data.restored.map(String):[])};
 }catch(_){return {hidden:new Set(),restored:new Set()};}
}
let dashboardVisibility=loadDashboardVisibility();
const dashboardContactDialog=$('dashboardContactDialog');
let dashboardContactTarget=null,dashboardContactOpener=null,dashboardContactHistory=false,dashboardContactPopPending=false;
function openDashboardContactDialog(student,opener){
 if(!dashboardContactDialog.hidden||dashboardContactPopPending||String(student.id)===String(PJMC.myStudentId))return;
 const id=String(student.id),restore=dashboardVisibility.hidden.has(id);
 dashboardContactTarget={id,restore};dashboardContactOpener=opener;
 $('dashboardContactTitle').textContent=restore?'Dashboard में जोड़ें?':'Dashboard से हटाएँ?';
 $('dashboardContactName').textContent=student.student_name||'Student';
 paintAvatar($('dashboardContactPhoto'),student);
 $('dashboardContactText').textContent=restore?'यह Student फिर से आपकी Chat सूची में दिखाई देगा।':'यह Student Chat सूची से हट जाएगा। आप Search से उसे ढूँढ सकते हैं। आपकी Chat और Approval सुरक्षित रहेंगे।';
 $('dashboardContactConfirm').textContent=restore?'वापस जोड़ें':'हटाएँ';
 $('dashboardContactError').hidden=true;dashboardContactDialog.hidden=false;
 try{history.pushState({pjmcDashboardContact:true},'',location.href);dashboardContactHistory=true;}catch(_){dashboardContactHistory=false;}
 $('dashboardContactCancel').focus();
}
function closeDashboardContactDialog(fromPop=false){
 if(dashboardContactDialog.hidden)return;
 dashboardContactDialog.hidden=true;dashboardContactTarget=null;
 if(dashboardContactOpener?.isConnected)dashboardContactOpener.focus();else search.focus({preventScroll:true});
 dashboardContactOpener=null;
 if(dashboardContactHistory&&!fromPop){dashboardContactPopPending=true;try{history.back();}catch(_){dashboardContactPopPending=false;}}
 dashboardContactHistory=false;
}
$('dashboardContactCancel').onclick=()=>closeDashboardContactDialog();
dashboardContactDialog.onclick=e=>{if(e.target===dashboardContactDialog)closeDashboardContactDialog();};
$('dashboardContactConfirm').onclick=()=>{
 if(!dashboardContactTarget)return;
 const {id,restore}=dashboardContactTarget;
 const next={hidden:new Set(dashboardVisibility.hidden),restored:new Set(dashboardVisibility.restored)};
 if(restore){next.hidden.delete(id);next.restored.add(id);}else{next.hidden.add(id);next.restored.delete(id);}
 try{localStorage.setItem(dashboardVisibilityKey,JSON.stringify({hidden:[...next.hidden],restored:[...next.restored]}));}
 catch(_){const error=$('dashboardContactError');error.textContent='इस डिवाइस पर बदलाव सेव नहीं हो पाया।';error.hidden=false;return;}
 dashboardVisibility=next;closeDashboardContactDialog();renderList();
};
window.addEventListener('popstate',e=>{
 if(dashboardContactPopPending){dashboardContactPopPending=false;e.stopImmediatePropagation();return;}
 if(!dashboardContactDialog.hidden){closeDashboardContactDialog(true);e.stopImmediatePropagation();}
},true);
window.addEventListener('keydown',e=>{
 if(dashboardContactDialog.hidden)return;
 if(e.key==='Escape'){e.preventDefault();e.stopImmediatePropagation();closeDashboardContactDialog();}
 if(e.key==='Tab'){e.preventDefault();const cancel=$('dashboardContactCancel'),confirm=$('dashboardContactConfirm');(document.activeElement===cancel?confirm:cancel).focus();}
},true);
window.addEventListener('storage',e=>{if(e.key===dashboardVisibilityKey||e.key===null){dashboardVisibility=loadDashboardVisibility();if(!dashboardContactDialog.hidden)closeDashboardContactDialog();renderList();}});
// Direct long-press confirmation; ordinary taps and vertical scrolling stay intact.
const DASHBOARD_HOLD_MS=550,DASHBOARD_HOLD_SLOP=10;
let dashboardHold=null,dashboardHoldClick=null;
function cancelDashboardHold(){
 if(!dashboardHold)return;
 clearTimeout(dashboardHold.timer);dashboardHold=null;
}
function suppressDashboardHoldClick(e){
 const held=dashboardHoldClick;
 if(!held||Date.now()>held.until){dashboardHoldClick=null;return;}
 if(e.detail===0)return; // Keep keyboard activation available.
 dashboardHoldClick=null;e.preventDefault();e.stopImmediatePropagation();
}
window.addEventListener('click',suppressDashboardHoldClick,true);
window.addEventListener('pointerdown',e=>{
 // A new deliberate press (including a popup button) is not the held gesture.
 if(dashboardHold&&e.pointerId!==dashboardHold.pointerId)cancelDashboardHold();
 dashboardHoldClick=null;
},true);
window.addEventListener('pointermove',e=>{
 const h=dashboardHold;if(!h||e.pointerId!==h.pointerId)return;
 if(Math.hypot(e.clientX-h.x,e.clientY-h.y)>DASHBOARD_HOLD_SLOP)cancelDashboardHold();
},true);
function finishDashboardHold(e){
 if(dashboardHold?.pointerId===e.pointerId)cancelDashboardHold();
 if(dashboardHoldClick?.pointerId===e.pointerId)dashboardHoldClick.until=Date.now()+900;
}
window.addEventListener('pointerup',finishDashboardHold,true);
window.addEventListener('pointercancel',finishDashboardHold,true);
window.addEventListener('blur',cancelDashboardHold);
list.addEventListener('scroll',cancelDashboardHold,{passive:true});
function bindDashboardContactHold(row,student){
 row.classList.add('dashboard-contact-hold');row.tabIndex=0;
 row.setAttribute('aria-description','लंबा दबाकर Dashboard की सूची बदलें।');
 row.addEventListener('pointerdown',e=>{
  if(!e.isPrimary||e.button!==0||!dashboardContactDialog.hidden)return;
  cancelDashboardHold();
  const h={pointerId:e.pointerId,x:e.clientX,y:e.clientY,timer:null};dashboardHold=h;
  h.timer=setTimeout(()=>{
   if(dashboardHold!==h||!row.isConnected)return;
   dashboardHold=null;
   dashboardHoldClick={pointerId:h.pointerId,until:Infinity};
   openDashboardContactDialog(student,row);
  },DASHBOARD_HOLD_MS);
 });
 row.addEventListener('pointerleave',e=>{
  if(dashboardHold?.pointerId===e.pointerId&&e.pointerType==='mouse')cancelDashboardHold();
 });
 row.addEventListener('contextmenu',e=>{
  e.preventDefault();e.stopPropagation();
  // Desktop right-click opens the same dialog, never a context menu.
  if(e.button===2&&e.pointerType!=='touch'&&e.pointerType!=='pen'&&!dashboardHold&&!dashboardHoldClick&&dashboardContactDialog.hidden)openDashboardContactDialog(student,row);
 });
 row.addEventListener('dragstart',e=>e.preventDefault());
 row.addEventListener('keydown',e=>{
  if(e.target!==row)return;
  if((e.shiftKey&&e.key==='F10')||e.key==='ContextMenu'){
   e.preventDefault();openDashboardContactDialog(student,row);
  }else if(e.key==='Enter'||e.key===' '){e.preventDefault();row.click();}
 });
}

function renderList(){
 cancelDashboardHold();
 const term=search.value.trim().toLowerCase();
 const hasSearch=term!=='';
 const arr=PJMC.students.filter(s=>{
  if(String(s.id)===PJMC.myStudentId)return false;

  const matchesSearch=[s.student_name,s.admission_no].join(" ").toLowerCase().includes(term);
  if(hasSearch)return matchesSearch;
  if(dashboardVisibility.hidden.has(String(s.id)))return false;
  if(dashboardVisibility.restored.has(String(s.id)))return true;

  /* Default list: Class 10 + students जिनसे पहले actual message/chat हुआ है. */
  const a=activity.get(uidFor(s.id));
  const hasExistingChat=!!a?.lastMessage || !!a?.updatedAt;
  return isClass10Student(s) || hasExistingChat;
 });
 arr.sort((a,b)=>(activity.get(uidFor(b.id))?.updatedAt?.toMillis?.()||0)-(activity.get(uidFor(a.id))?.updatedAt?.toMillis?.()||0)||String(a.student_name).localeCompare(String(b.student_name)));

 list.innerHTML="";
 const unreadTotal=[...activity.values()].reduce((n,a)=>n+(Number(a?.unread)||0),0);const nu=document.getElementById('navUnread');if(nu){nu.textContent=String(unreadTotal>99?'99+':unreadTotal);nu.style.display=unreadTotal?'grid':'none';}
 const adminActivity=activity.get('__admin__')||{};
 const admin=document.createElement("div");admin.className="row";
 admin.innerHTML=`<button type="button" class="contact-photo" aria-label="शिवम सर की प्रोफ़ाइल"><img class="avatar" src="${esc(adminContact.photo_url)}" alt="शिवम सर"></button><div class="info"><div class="top"><div class="name">${esc(adminContact.student_name)}</div><div class="time">${time(adminActivity.updatedAt)}</div></div><div class="preview">${typingPreviewText('__admin__',adminActivity.lastMessage||'शिवम् सर से बात करें')}</div></div>${adminActivity.unread?'<div class="badge">'+(adminActivity.unread>99?'99+':adminActivity.unread)+'</div>':''}`;
 admin.onclick=()=>{if(me)openAdmin();else showToast("चैट कनेक्ट हो रही है।");};admin.dataset.cid=adminConversationId();admin.classList.toggle('is-current',admin.dataset.cid===activeConversationId);admin.querySelector('.contact-photo').onclick=e=>{e.stopPropagation();showContactProfile(adminContact,e.currentTarget);};list.appendChild(admin);

 for(const s of arr){
  const a=activity.get(uidFor(s.id)),row=document.createElement("div");row.className="row";
  row.innerHTML=`<button type="button" class="contact-photo" aria-label="${esc(s.student_name)} की प्रोफ़ाइल"><img class="avatar" src="${esc(contactAvatarUrl(s))}" alt="${esc(s.student_name)}"></button><div class="info"><div class="top"><div class="name">${esc(s.student_name||"Student")}</div><div class="time">${time(a?.updatedAt)}</div></div><div class="preview">${typingPreviewText(uidFor(s.id),a?.lastMessage||('Admission: '+(s.admission_no||'-')))}</div></div>${a?.unread?`<div class="badge">${a.unread>99?'99+':a.unread}</div>`:""}`;
  row.onclick=()=>{if(me)openStudent(s);else showToast("चैट कनेक्ट हो रही है।");};row.dataset.cid=pairId(PJMC.myUid,uidFor(s.id));row.classList.toggle('is-current',row.dataset.cid===activeConversationId);row.querySelector('.contact-photo').onclick=e=>{e.stopPropagation();showContactProfile(s,e.currentTarget);};bindDashboardContactHold(row,s);list.appendChild(row);
 }
 if(!arr.length)list.insertAdjacentHTML('beforeend','<div class="empty">कोई student नहीं मिला।</div>');
}

function startAnnouncementListener(){
 stopAnnouncements?.();
 stopAnnouncements=onSnapshot(query(collection(db,'announcements'),orderBy('createdAt','desc'),limit(30)),snap=>{
   announcementData.clear(); const now=Date.now();
   snap.forEach(s=>{const d=s.data()||{};const exp=d.expiresAt?.toDate?.()?.getTime?.()||0;if(d.active!==false&&(!exp||exp>now))announcementData.set(s.id,{id:s.id,...d});});
   renderAnnouncements();
 },e=>console.warn('Announcement listener',e));
}

// Dashboard listeners are authorized by the existing approval documents.
function isApprovedStudentPair(entry,cid,selfUid,peerUid){
 return !!entry && entry.status==='approved' &&
  ((entry.studentA===selfUid && entry.studentB===peerUid) ||
   (entry.studentB===selfUid && entry.studentA===peerUid)) &&
  pairId(selfUid,peerUid)===cid &&
  (!entry.conversationId || entry.conversationId===cid);
}

function stopActivityListeners(){
 ++activityGeneration;
 if(activityStartupTimer!==null){clearTimeout(activityStartupTimer);activityStartupTimer=null;}
 activityUnsubs.splice(0).forEach(stop=>{try{stop();}catch(_){}});
 for(const entry of peerActivityListeners.values()){
  for(const stop of [entry.approvalStop,...entry.chatStops]){
   if(stop){try{stop();}catch(_){}}
  }
 }
 peerActivityListeners.clear();
 activitySeenSignatures.clear();
 activity.clear();typingPreviews.clear();initialActivityLoaded=false;
}

function startActivityListeners(){
 stopActivityListeners();
 if(!me || me.uid!==PJMC.myUid)return;
 const generation=activityGeneration,selfUid=me.uid;
 const isCurrent=()=>generation===activityGeneration && me?.uid===selfUid && auth.currentUser?.uid===selfUid;
 const clearPeerActivity=(key,cid)=>{
  const changed=activity.delete(key);
  const typingChanged=typingPreviews.delete(key);
  activitySeenSignatures.delete(cid);
  if(changed || typingChanged)renderList();
 };
 const listenConversation=(key,cid,valid,onError)=>onSnapshot(doc(db,'conversations',cid),snap=>{
  if(!valid())return;
  if(!snap.exists()){
   activity.delete(key);renderList();return;
  }
  const d=snap.data()||{};
  d.unread=activityUnread(cid,d)?1:0;
  activity.set(key,d);handleActivityUpdate(cid,d);renderList();
 },onError);
 const listenTyping=(key,cid,valid,onError)=>onSnapshot(doc(db,'typing',cid),snap=>{
  if(!valid())return;
  const d=snap.exists()?snap.data():null;
  if(d&&d.uid!==selfUid&&d.isTyping===true&&Date.now()-Number(d.updatedMs||0)<TYPING_REMOTE_STALE_MS)typingPreviews.set(key,d);
  else typingPreviews.delete(key);
  renderList();
 },onError);
 const adminCid=adminConversationId();
 activityUnsubs.push(listenConversation('__admin__',adminCid,isCurrent,err=>{
  if(!isCurrent())return;
  console.error('Dashboard admin conversation listener failed',adminCid,err);
  showToast('Chat list sync नहीं हुआ: '+(err?.code||err?.message||'Firebase error'));
 }));
 activityUnsubs.push(listenTyping('__admin__',adminCid,isCurrent,err=>{
  if(isCurrent())console.warn('Dashboard admin typing listener failed',adminCid,err);
 }));
 for(const student of PJMC.students){
  const uid=uidFor(student.id);
  if(uid===selfUid || peerActivityListeners.has(uid))continue;
  const cid=pairId(selfUid,uid);
  const entry={approvalStop:null,chatStops:[],revision:0,authorized:false};
  peerActivityListeners.set(uid,entry);
  const current=()=>isCurrent() && peerActivityListeners.get(uid)===entry;
  const detachChat=()=>{
   ++entry.revision;entry.authorized=false;
   entry.chatStops.splice(0).forEach(stop=>{try{stop();}catch(_){}});
   clearPeerActivity(uid,cid);
  };
  const revoke=()=>{
   detachChat();
   if(activeConversationId===cid){closeChat(false,true);}
  };
  // Students may get a specific approval document, but may not list the collection.
  entry.approvalStop=onSnapshot(doc(db,'approvals',cid),{includeMetadataChanges:true},snap=>{
   if(!current() || snap.metadata.fromCache || snap.metadata.hasPendingWrites)return;
   if(!isApprovedStudentPair(snap.data(),cid,selfUid,uid)){revoke();return;}
   if(entry.authorized)return;
   entry.authorized=true;
   const revision=++entry.revision;
   const valid=()=>current() && entry.authorized && entry.revision===revision;
   const failed=err=>{
    if(!valid())return;
    if(err?.code==='permission-denied')revoke();else detachChat();
    console.warn('Approved dashboard listener stopped',cid,err?.code||err?.message||err);
   };
   entry.chatStops.push(listenConversation(uid,cid,valid,failed));
   entry.chatStops.push(listenTyping(uid,cid,valid,failed));
  },err=>{
   if(!current())return;
   revoke();
   console.warn('Dashboard approval listener stopped',cid,err?.code||err?.message||err);
  });
 }
 activityStartupTimer=setTimeout(()=>{if(isCurrent())initialActivityLoaded=true;activityStartupTimer=null;},1200);
 renderList();
}

let typingHideTimer=null;

/* =========================================================
   TYPING INDICATOR + ADMIN LIVE TYPING PREVIEW
   ========================================================= */

const TYPING_PUBLISH_DELAY_MS=140;
const TYPING_IDLE_MS=3000;
const TYPING_REMOTE_STALE_MS=5000;

function clearTypingTimer(){
 if(typingHideTimer){
  clearTimeout(typingHideTimer);
  typingHideTimer=null;
 }
}

function hideTypingNow(){
 clearTypingTimer();
 if(!typing)return;
 typing.style.display="none";
 typing.innerHTML="";
}

function renderTypingIndicator(label="typing"){
 if(!typing)return;

 typing.innerHTML=
  `<div class="typing-wrap">`+
  `<span class="typing-label">${esc(label)}</span>`+
  `<span class="typing-dots"><i class="typing-dot"></i><i class="typing-dot"></i><i class="typing-dot"></i></span>`+
  `</div>`;

 typing.style.display="block";

 if(typing.parentNode!==messages){
  messages.appendChild(typing);
 }
}

async function writeOwnTyping(cid,isTyping,text=""){
 if(!me||!cid)return;

 const cleanText=String(text||"").trim().substring(0,500);
 const active=isTyping && cleanText!=="";
 const stamp=Date.now();

 try{
  await setDoc(
   doc(db,"typing",cid),
   {
    uid:me.uid,
    name:PJMC.myName,
    isTyping:active,
    text:active?cleanText:"",
    updatedMs:stamp
   },
   {merge:true}
  );

  /* Dashboard preview: publish a lightweight typing state for this conversation. */
  await setDoc(doc(db,"typing_preview",cid),{uid:me.uid,name:PJMC.myName,text:active?cleanText:"",isTyping:active,updatedMs:stamp},{merge:true});
 }catch(e){
  console.warn("Typing state write failed:",e);
 }
}

function scheduleTypingClear(cid){
 if(typingIdleTimer){
  clearTimeout(typingIdleTimer);
  typingIdleTimer=null;
 }

 if(!cid)return;

 typingIdleTimer=setTimeout(()=>{
  typingIdleTimer=null;
  writeOwnTyping(cid,false,"");
 },TYPING_IDLE_MS);
}

function publishOwnTyping(){
 if(!me||!activeConversationId)return;

 const cid=activeConversationId;
 const value=input.value.trim();

 if(typingDebounceTimer){
  clearTimeout(typingDebounceTimer);
  typingDebounceTimer=null;
 }

 if(!value){
  typingLastText="";
  if(typingIdleTimer){
   clearTimeout(typingIdleTimer);
   typingIdleTimer=null;
  }
  writeOwnTyping(cid,false,"");
  return;
 }

 typingLastText=value;

 typingDebounceTimer=setTimeout(()=>{
  typingDebounceTimer=null;

  if(!me||activeConversationId!==cid)return;

  writeOwnTyping(cid,true,value);
  scheduleTypingClear(cid);
 },TYPING_PUBLISH_DELAY_MS);
}

async function clearOwnTyping(cid){
 if(typingDebounceTimer){
  clearTimeout(typingDebounceTimer);
  typingDebounceTimer=null;
 }

 if(typingIdleTimer){
  clearTimeout(typingIdleTimer);
  typingIdleTimer=null;
 }

 typingLastText="";

 if(cid){
  await writeOwnTyping(cid,false,"");
 }
}

function bindTypingLifecycle(){
 if(typingLifecycleBound)return;
 typingLifecycleBound=true;

 document.addEventListener(
  "visibilitychange",
  ()=>{
   if(document.visibilityState!=="visible"){
    clearOwnTyping(activeConversationId);
   }
  },
  {passive:true}
 );

 window.addEventListener(
  "pagehide",
  ()=>{
   clearOwnTyping(activeConversationId);
  },
  {passive:true}
 );
}

function clearChat(){
 if(stopMessages)stopMessages();
 if(stopTyping)stopTyping();
 if(stopReactions)stopReactions();
 stopPresenceWatchers();

 stopMessages=stopTyping=stopReactions=null;
 reactionData.clear();
 currentMessages=[];

 hideTypingNow();

 if(typing.parentNode!==messages){
  messages.appendChild(typing);
 }
}

function clearSelectedFile(){
 selectedFile=null;fileInput.value='';cameraInput.value='';
 filePreview.style.display='none';filePreview.innerHTML='';
}

function renderMedia(m){
 if(!m.fileUrl)return '';
 const kind=m.type||m.kind;
 if(kind==='image'||kind==='gif')return `<button type="button" class="pj-photo-thumb" data-chat-photo aria-label="फोटो खोलें"><img class="media-image" src="${esc(m.fileUrl)}" alt="${esc(m.fileName||'फोटो')}"></button>`;
 if(kind==='video')return PJMCChatMedia.videoHTML(m.fileUrl,m.fileSize,activeConversationId+'/'+m.id);
 if(kind==='audio')return `<audio class="media-audio" src="${esc(m.fileUrl)}" controls></audio>`;
 const icon=(m.mime||'').includes('pdf')?'📄':'📎';
 return `<a class="media-file" href="${esc(m.fileUrl)}" target="_blank" rel="noopener"><span class="file-icon">${icon}</span><span><b>${esc(m.fileName||'Document')}</b><small style="display:block;color:#667781">${Math.max(1,Math.round((m.fileSize||0)/1024))} KB</small></span></a>`;
}
async function loadHiddenStates(cid=activeConversationId){
 hiddenMessageKeys.clear();
 try{
  const snap=await getDocs(query(collection(db,'messages_state'),where('uid','==',me.uid),where('cid','==',cid)));
  snap.forEach(d=>{const v=d.data();if(v.hidden&&activeConversationId===cid&&v.cid===cid)hiddenMessageKeys.add(v.messageId);});
 }catch(_){}
}
async function loadClearMarker(cid=activeConversationId){
 currentClearAt=0;
 try{
  const s=await getDoc(doc(db,'chat_clears',cid+'__'+me.uid));
  if(activeConversationId===cid && s.exists())currentClearAt=s.data().clearAt?.toMillis?.()||0;
 }catch(_){}
}
function renderReplyQuote(m){
 return m.replyToId?`<div class="reply-quote"><b>${esc(m.replyToSender||'Message')}</b>${esc(m.replyToText||'')}</div>`:'';
}
function attachGesture(el,m){
 let hold=null,held=false;
 el.addEventListener('click',e=>{if(held){held=false;e.stopImmediatePropagation();e.preventDefault();}},true);
 const open=()=>{held=true;currentMessageForAction=m;reportSourceCid=activeConversationId;$('actionReport').hidden=!me || m.senderUid===me.uid || m.deletedForEveryone || (activeConversationId===adminConversationId() && m.deletedForStudent);actionDeleteEveryone.style.display=(m.senderUid===me.uid || activeConversationId===adminConversationId())?'block':'none';messageActions.style.display='flex';};
 el.addEventListener('contextmenu',e=>{e.preventDefault();open();});
 el.addEventListener('pointerdown',()=>{held=false;hold=setTimeout(open,520);});
 ['pointerup','pointercancel','pointerleave'].forEach(ev=>el.addEventListener(ev,()=>clearTimeout(hold)));
}
function startReply(m){
 replyTarget=m;
 replyTitle.textContent='Reply to '+(m.senderName||'Message');
 replyText.textContent=m.text||m.fileName||'';
 replyBar.style.display='flex';input.focus();messageActions.style.display='none';
}
function renderStudentMessageNode(m){
 if(currentClearAt && (m.createdAt?.toMillis?.()||0)<=currentClearAt)return null;
 if(hiddenMessageKeys.has(m.id))return null;
 const d=document.createElement('div');
 d.id='legacy-msg-'+m.id;
 d.className='msg '+(m.senderUid===me.uid?'me':'them')+(m.deletedForEveryone?' deleted':'');
 let body='';
 const hiddenByStudent = m.deletedForStudent === true && activeConversationId === adminConversationId();
 if(m.deletedForEveryone || hiddenByStudent) body='<div><i>This message was deleted by you</i></div>';
 else body=(m.forwarded?'<div class="forwarded-label">↗ Forwarded</div>':'')+renderReplyQuote(m)+`<div class="msg-text">${renderLegacyText(m.text||'')}</div>`+(m.edited?'<div style="font-size:10px;color:#758398">edited</div>':'')+(m.fileUrl?renderMedia(m):'');
 let tick='';
 if(m.senderUid===me.uid){tick=m.seen?'<span class="ticks seen">✓✓</span>':m.delivered?'<span class="ticks">✓✓</span>':'<span class="ticks">✓</span>';}
 d.innerHTML=body+renderReactions(m)+`<div class="meta">${time(m.createdAt)} ${tick}</div>`;
 attachGesture(d,m);return d;
}


function renderReactions(m){
 const groups=reactionData.get(m.id)||{};
 const arr=Object.entries(groups).map(([emoji,v])=>({emoji,count:v.count,mine:v.mine})).filter(x=>x.count>0);
 if(!arr.length)return '';
 return '<div class="reaction-row">'+arr.map(x=>`<button class="reaction-pill" data-react-message="${esc(m.id)}" data-react-emoji="${esc(x.emoji)}">${esc(x.emoji)} ${x.count}</button>`).join('')+'</div>';
}
function renderCurrentMessages(shouldStick=false){
 const restorePlayers=PJMCChatMedia.keepVideos(messages);
 messages.innerHTML='';
 const visible=searchableMessages();
 if(!visible.length){refreshChatFind();messages.innerHTML='<div class="empty">अभी कोई message नहीं है।</div>';messages.appendChild(typing);return;}
 visible.forEach(m=>{const n=renderStudentMessageNode(m);if(n)messages.appendChild(n);});
 restorePlayers();messages.appendChild(typing);refreshChatFind();if(shouldStick && chatFind.hidden)messages.scrollTop=messages.scrollHeight;
}
function startReactionListener(){
 stopReactions?.();reactionData.clear();
 if(!activeConversationId)return;
 stopReactions=onSnapshot(collection(db,'conversations',activeConversationId,'reactions'),snap=>{
   reactionData.clear();
   snap.forEach(d=>{const v=d.data()||{},mid=v.messageId;if(!mid)return;const e=v.emoji||'';const g=reactionData.get(mid)||{};const row=g[e]||{count:0,mine:false};row.count++;if(v.uid===me.uid)row.mine=true;g[e]=row;reactionData.set(mid,g);});
   renderCurrentMessages();
 },()=>{});
}
function openReactionPicker(m){currentMessageForAction=m;messageActions.style.display='none';reactionPicker.style.display='flex';}
async function saveReaction(emoji){
 const m=currentMessageForAction;if(!m||!activeConversationId||!me)return;
 try{
  const id=activeConversationId+'__'+m.id+'__'+me.uid;const ref=doc(db,'conversations',activeConversationId,'reactions',id);
  const existing=reactionData.get(m.id)||{};const mineEmoji=Object.keys(existing).find(e=>existing[e]?.mine);
  if(mineEmoji===emoji) await deleteDoc(ref);
  else await setDoc(ref,{cid:activeConversationId,messageId:m.id,uid:me.uid,emoji,createdAt:serverTimestamp()},{merge:true});
  reactionPicker.style.display='none';
 }catch(e){showToast('Reaction failed: '+e.message);}
}
function closeReactionPicker(){reactionPicker.style.display='none';}
function initEmojiPicker(){
 const emojis='😀 😃 😄 😁 😆 😅 😂 🙂 🙃 😉 😊 😍 😘 😎 🤩 🥳 😇 🤗 🤔 😐 😑 🙄 😏 😢 😭 😡 😱 😮 😴 🤝 👍 👎 👌 ✌️ ❤️ 🧡 💛 💚 💙 💜 🖤 🤍 💯 🔥 🎉 🙏 👏 💪 ✅ ❌ ⭐'.split(' ');
 emojiPicker.innerHTML=emojis.map(e=>`<button type="button" data-emoji="${esc(e)}">${e}</button>`).join('');
 emojiPicker.querySelectorAll('[data-emoji]').forEach(b=>b.onclick=()=>{const e=b.dataset.emoji;const st=input.selectionStart??input.value.length;input.value=input.value.slice(0,st)+e+input.value.slice(input.selectionEnd??st);input.focus();input.setSelectionRange(st+e.length,st+e.length);input.dispatchEvent(new Event('input'));});
}
async function startVoiceRecording(){
 if(!activeConversationId||!navigator.mediaDevices?.getUserMedia){showToast('इस device/browser में voice recording उपलब्ध नहीं है।');return;}
 if(mediaRecorder){stopVoiceRecording();return;}
 try{
  recordingStream=await navigator.mediaDevices.getUserMedia({audio:true});
  const types=['audio/webm;codecs=opus','audio/webm','audio/ogg'];
  const mime=types.find(t=>MediaRecorder.isTypeSupported(t))||'';
  mediaRecorder=mime?new MediaRecorder(recordingStream,{mimeType:mime}):new MediaRecorder(recordingStream);
  recordingChunks=[];recordingStartedAt=Date.now();recordingBar.style.display='flex';micBtn.classList.add('recording');recordingStop.textContent='Stop';
  const tick=()=>{const s=Math.floor((Date.now()-recordingStartedAt)/1000);recordingTime.textContent=String(Math.floor(s/60)).padStart(2,'0')+':'+String(s%60).padStart(2,'0');};tick();recordingTimer=setInterval(tick,500);
  mediaRecorder.ondataavailable=e=>{if(e.data?.size)recordingChunks.push(e.data);};
  mediaRecorder.onstop=()=>{const type=mediaRecorder?.mimeType||'audio/webm';const ext=type.includes('ogg')?'ogg':'webm';const blob=new Blob(recordingChunks,{type:type.split(';')[0]});const file=new File([blob],`voice_${Date.now()}.${ext}`,{type:type.split(';')[0]});recordingChunks=[];if(recordingStream)recordingStream.getTracks().forEach(t=>t.stop());recordingStream=null;mediaRecorder=null;clearInterval(recordingTimer);recordingTimer=null;recordingBar.style.display='none';micBtn.classList.remove('recording');if(file.size>30*1024*1024){showToast('Voice file बहुत बड़ी है।');return;}chooseFile(file);};
  mediaRecorder.start(250);
 }catch(e){if(recordingStream)recordingStream.getTracks().forEach(t=>t.stop());recordingStream=null;mediaRecorder=null;recordingBar.style.display='none';micBtn.classList.remove('recording');showToast('Microphone permission नहीं मिली।');}
}
function stopVoiceRecording(){try{if(mediaRecorder && mediaRecorder.state!=='inactive')mediaRecorder.stop();}catch(_){} }
function cancelVoiceRecording(){try{if(mediaRecorder&&mediaRecorder.state!=='inactive'){mediaRecorder.onstop=null;mediaRecorder.stop();}}catch(_){} if(recordingStream)recordingStream.getTracks().forEach(t=>t.stop());recordingStream=null;mediaRecorder=null;clearInterval(recordingTimer);recordingTimer=null;recordingBar.style.display='none';micBtn.classList.remove('recording');recordingChunks=[];}
async function openForwardPicker(){
 if(!currentMessageForAction)return;
 forwardList.innerHTML='<div class="empty">Destinations loading...</div>';forwardOverlay.style.display='flex';forwardSearch.value='';
 const dests=[{key:adminConversationId(),title:'PJMC Admin',sub:'Admin Chat',photo:'../assets/images/default-usermsg.png',cid:adminConversationId()}];
 for(const st of PJMC.students){
  if(String(st.id)===PJMC.myStudentId)continue;
  const cid=pairId(me.uid,uidFor(st.id));
  try{const a=await getDoc(doc(db,'approvals',cid));if(a.exists()&&a.data().status==='approved')dests.push({key:cid,title:st.student_name||'Student',sub:'Approved Student Chat',photo:st.photo_url||'../assets/images/default-user.png',cid});}catch(_){ }
 }
 cachedForwardDestinations=dests;renderForwardDestinations(dests);
}
function renderForwardDestinations(dests){
 const term=forwardSearch.value.trim().toLowerCase();forwardList.innerHTML='';const arr=dests.filter(d=>(d.title+' '+d.sub).toLowerCase().includes(term));
 if(!arr.length){forwardList.innerHTML='<div class="empty">कोई destination नहीं मिला।</div>';return;}
 arr.forEach(d=>{const row=document.createElement('div');row.className='forward-item';row.innerHTML=`<img src="${esc(d.photo)}" alt=""><div class="fi-main"><div class="fi-name">${esc(d.title)}</div><div class="fi-sub">${esc(d.sub)}</div></div>`;row.onclick=()=>forwardCurrentMessage(d);forwardList.appendChild(row);});
}
let cachedForwardDestinations=[];
async function forwardCurrentMessage(dest){
 const m=currentMessageForAction;if(!m||!dest)return;
 try{
  const c=doc(db,'conversations',dest.cid);const recipientUid=dest.cid===adminConversationId()?'admin':dest.cid.split('__').find(x=>x!==me.uid)||'';const data={text:m.text||'',type:m.type||'text',senderUid:me.uid,senderName:PJMC.myName,senderRole:'student',recipientUid,createdAt:serverTimestamp(),delivered:false,seen:false,forwarded:true,originalMessageId:m.id,originalConversationId:activeConversationId};
  if(m.fileUrl){data.fileUrl=m.fileUrl;data.filePath=m.filePath||'';data.fileName=m.fileName||'';data.fileSize=m.fileSize||0;data.mime=m.mime||'';}
  const sentRef=await addDoc(collection(c,'messages'),data);
  const preview=data.type==='image'||data.type==='gif'?'📷 Photo':data.type==='video'?'🎥 Video':data.type==='audio'?'🎙 Audio':('↗ '+(m.text||m.fileName||'Message').substring(0,480));
  await setDoc(c,{conversationId:dest.cid,updatedAt:serverTimestamp(),lastMessage:preview,lastSenderUid:me.uid,lastSenderName:PJMC.myName},{merge:true});
  forwardOverlay.style.display='none';messageActions.style.display='none';showToast('Message forwarded');
 }catch(e){showToast('Forward failed: '+e.message);}
}
function showConversation(student,cid,sub){
 closeFind();liveFindCursor=olderCursor=null;liveHasOlder=olderAvailable=false;
 const previousConversationId=activeConversationId;
 if(previousConversationId && previousConversationId!==cid){
  clearOwnTyping(previousConversationId);
 }

 enterChatHistory(cid);
 activeStudent=student;
 activeConversationId=cid;
 setTimeout(()=>renderLegacyPinnedBar(cid),180);
 typingLastText="";
 hideNewMessages();
 welcome.style.display="none";header.style.display="flex";messages.style.display="block";composer.style.display="flex";
 paintAvatar($('havatar'),student || adminContact);
 $('headerProfile').setAttribute('aria-label',(student?.student_name || 'शिवम सर')+' की प्रोफ़ाइल');
 for(const row of list.querySelectorAll('[data-cid]'))row.classList.toggle('is-current',row.dataset.cid===cid);
 $("hname").textContent=student?.student_name||"PJMC Admin";$("hsub").textContent=sub||"Realtime";
 if(activeConversationId.startsWith("admin__")){$("hsub").textContent="Admin • Realtime";}else{startPeerPresence(student);}
 appBox.classList.add("mobile-chat");clearChat();clearSelectedFile();replyTarget=null;replyBar.style.display='none';applyChatWallpaper();
 Promise.all([loadHiddenStates(cid),loadClearMarker(cid)]).then(()=>{
  if(activeConversationId!==cid)return;
  let firstMessageSnapshot=true;
  stopMessages=onSnapshot(query(collection(db,"conversations",cid,"messages"),orderBy("createdAt","desc"),limit(300)),snap=>{
   if(activeConversationId!==cid)return;
   liveFindCursor=snap.docs.at(-1)||null;liveHasOlder=snap.size===300;
   if(!olderMessages.size){olderCursor=liveFindCursor;olderAvailable=liveHasOlder;}
   const wasBottom=isAtBottom();
   if(!chatFind.hidden && olderMessages.size && snap.size===300){
     const floor=snap.docs.at(-1).data().createdAt?.toMillis?.();
     for(const old of currentMessages){if(floor && old.createdAt?.toMillis?.()<floor)olderMessages.set(old.id,old);}
   }
   const oldIds=new Set(currentMessages.map(x=>x.id));
   const oldCount=currentMessages.length;
   currentMessages=[];snap.forEach(x=>currentMessages.push({id:x.id,...x.data()}));currentMessages.reverse();
   const incomingNew=firstMessageSnapshot?0:currentMessages.filter(m=>!oldIds.has(m.id)&&m.senderUid!==me.uid).length;
   renderCurrentMessages(wasBottom);
   const visibleActive=(activeConversationId===cid&&document.visibilityState==='visible');
   markIncomingDeliveredSeen(cid,currentMessages,visibleActive&&wasBottom);
   if(visibleActive&&wasBottom){hideNewMessages();markConversationSeen(cid);}
   else if(incomingNew>0){showNewMessages(incomingNew);}
   firstMessageSnapshot=false;
  },e=>{console.error("Messages listener failed",cid,e);showToast("Messages load नहीं हुए: "+(e?.code||e.message));});
  startReactionListener();
  stopTyping=onSnapshot(doc(db,"typing",cid),snap=>{
   clearTypingTimer();

   if(!snap.exists()){
    hideTypingNow();
    return;
   }

   const t=snap.data()||{};
   const age=Date.now()-Number(t.updatedMs||0);
   const remoteTyping=
    !!t.uid &&
    t.uid!==me.uid &&
    t.isTyping===true &&
    age<TYPING_REMOTE_STALE_MS;

   if(remoteTyping){
    renderTypingIndicator(t.name||"typing");
    typingHideTimer=setTimeout(
     hideTypingNow,
     Math.max(0,TYPING_REMOTE_STALE_MS-age)
    );
   }else{
    hideTypingNow();
   }
  },()=>hideTypingNow());
  });
 }

function openAdmin(){
 showConversation(adminContact,adminConversationId(),"Admin • Realtime");
}

async function openStudent(s){
 const cid=pairId(me.uid,uidFor(s.id));
 try{
  const a=await getDocFromServer(doc(db,"approvals",cid));
  if(a.exists()&&isApprovedStudentPair(a.data(),cid,me.uid,uidFor(s.id))){
   showConversation(s,cid,"Approved • Realtime");return;
  }
  modalText.textContent=a.exists()&&a.data().status==="pending"
   ?"अपने मित्र से बात करने के लिए उनसे स्वीकृति लेना अनिवार्य है।"
   :`${s.student_name||"इस student"} से chat करने के लिए आपको उनसे स्वीकृति लेना अनिवार्य है।`;
  activeStudent=s;overlay.style.display="flex";
 }catch(e){showToast("Approval status load नहीं हुआ: "+e.message)}
}

cancel.onclick=()=>overlay.style.display="none";

request.onclick=async()=>{
 if(!activeStudent)return;
 request.disabled=true;request.textContent="Sending...";
 try{
  const target=uidFor(activeStudent.id),cid=pairId(me.uid,target);
  await setDoc(doc(db,"chat_requests",cid),{
   conversationId:cid,fromUid:me.uid,fromStudentId:PJMC.myStudentId,fromName:PJMC.myName,
   toUid:target,toStudentId:String(activeStudent.id),toName:activeStudent.student_name||"Student",
   status:"pending",requestedAt:serverTimestamp()
  },{merge:true});
  await setDoc(doc(db,"approvals",cid),{
   conversationId:cid,studentA:me.uid,studentB:target,status:"pending",requestedBy:me.uid,requestedAt:serverTimestamp()
  },{merge:true});
  overlay.style.display="none";showToast("आपके मित्र को approval request भेज दी गई।");
 }catch(e){showToast("Request failed: "+e.message)}
 finally{request.disabled=false;request.textContent="Request Friend Approval"}
};

function closeChat(fromPopState=false,permissionRevoked=false){
 closeFind();
 const closingConversationId=activeConversationId;
 list.querySelector('.is-current')?.classList.remove('is-current');
 clearOwnTyping(permissionRevoked?null:closingConversationId);

 clearChat();
 activeStudent=null;
 activeConversationId=null;
 typingLastText="";
 hideNewMessages();
 appBox.classList.remove("mobile-chat");
 welcome.style.display="flex";header.style.display="none";messages.style.display="none";composer.style.display="none";hideTypingNow();
 if(chatHistoryActive && !fromPopState){
  chatHistoryActive=false;
  try{history.back();}catch(_){}
 }else if(fromPopState){
  chatHistoryActive=false;
 }
}

back.onclick=()=>{if(!chatFind.hidden)closeFind();else closeChat(false);};
$('headerProfile').onclick=e=>{
 if(!me || !activeConversationId)return;
 const contact=activeConversationId===adminConversationId()?adminContact:PJMC.students.find(s=>pairId(me.uid,uidFor(s.id))===activeConversationId);
 showContactProfile(contact,e.currentTarget);
};

window.addEventListener("popstate",e=>{
 if(suppressChatPop){suppressChatPop=false;return;}
 const ed=document.getElementById('imageEditor');if(ed&&ed.style.display==='flex'){closeImageEditor(true);return;}
 const cs=document.getElementById('chatSettings');if(cs&&cs.style.display==='flex'){closeChatSettings(true);return;}
 const ca=document.getElementById('clearActions');if(ca&&ca.style.display==='flex'){closeClearConfirm();return;}
 const at=document.getElementById('attachmentSheet');if(at&&at.style.display==='flex'){at.style.display='none';return;}
 const ma=document.getElementById('messageActions');if(ma&&ma.style.display==='flex'){ma.style.display='none';return;}
 const fo=document.getElementById('forwardOverlay');if(fo&&fo.style.display==='flex'){fo.style.display='none';return;}
 const rp=document.getElementById('reactionPicker');if(rp&&rp.style.display==='flex'){rp.style.display='none';return;}
 if(profileHistoryActive||statusTabHistoryActive||statusHistoryActive)return;
 if(chatHistoryActive){closeChat(true);}
});

// WhatsApp-like main navigation, status list screen, profile photo viewer and safe Back behavior.
const statusTabScreen=document.getElementById('statusTabScreen'),statusTabContent=document.getElementById('statusTabContent'),statusTabBack=document.getElementById('statusTabBack'),statusTabAdd=document.getElementById('statusTabAdd'),profileViewer=document.getElementById('profileViewer'),profileFullImage=document.getElementById('profileFullImage'),profileFullName=document.getElementById('profileFullName');
const statusWrap=document.querySelector('.status-wrap');if(statusWrap&&statusTabContent)statusTabContent.appendChild(statusWrap);
const adminContact = {student_name:'शिवम सर', photo_url:'../assets/images/default-usermsg.png'};
function avatarPlaceholder(name){
 const initials = String(name || 'PJMC').trim().split(/\s+/u).slice(0,2)
   .map(word=>Array.from(word)[0]).join('').replace(/[<>&"']/g,'');
 return 'data:image/svg+xml;charset=utf-8,'+encodeURIComponent(
   '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 96 96"><rect width="96" height="96" rx="48" fill="#deebfb"/><text x="48" y="52" dy=".2em" text-anchor="middle" font-family="system-ui,sans-serif" font-size="31" font-weight="600" fill="#335681">'+initials+'</text></svg>');
}
function contactAvatarUrl(contact){
 const photo=contact.photo_url;
 return photo && (contact===adminContact || photo!==adminContact.photo_url) ? photo : avatarPlaceholder(contact.student_name);
}
function paintAvatar(img, contact){
 const name=contact.student_name || 'छात्र';
 img.alt=name;
 img.src=contactAvatarUrl(contact);
}
document.addEventListener('error', e=>{
 const img=e.target;
 if(img instanceof HTMLImageElement && img.matches('#havatar,.contact-photo img,#profileFullImage,#dashboardContactPhoto') && !img.src.startsWith('data:')){
   img.src=avatarPlaceholder(img.alt);
 }
},true);
let stopProfileApproval=null,profileRevision=0,profileOpener=null;
function showContactProfile(contact,opener){
 if(!contact)return;
 const isAdmin=contact===adminContact;
 if(!isAdmin && !me){showToast('चैट कनेक्ट होने के बाद प्रोफ़ाइल खोलें।');return;}
 stopProfileApproval?.();stopProfileApproval=null;
 const revision=++profileRevision;
 profileOpener=opener;
 const status=$('profileStatus'),details=$('profileDetails');
 details.hidden=true;
 profileFullName.textContent=contact.student_name || 'छात्र';
 paintAvatar(profileFullImage,contact);
 status.textContent=isAdmin?'PJMC एडमिन':'चैट की अनुमति जाँची जा रही है…';
 if(profileViewer.style.display!=='flex'){
   profileViewer.style.display='flex';profileViewer.setAttribute('aria-hidden','false');
   try{history.pushState({pjmcProfileViewer:true},'',location.href);profileHistoryActive=true;}catch(_){}
 }
 $('profileBack').focus();
 if(isAdmin)return;
 const viewerUid=me.uid,peerUid=uidFor(contact.id),cid=pairId(viewerUid,peerUid);
 stopProfileApproval=onSnapshot(doc(db,'approvals',cid),{includeMetadataChanges:true},snap=>{
   if(revision!==profileRevision || me?.uid!==viewerUid)return;
   const entry=snap.data() || {};
   const confirmed=!snap.metadata.fromCache && !snap.metadata.hasPendingWrites;
   const membersMatch=(!entry.studentA && !entry.studentB) ||
      (entry.studentA && entry.studentB && pairId(entry.studentA,entry.studentB)===cid);
   const approved=confirmed && entry.status==='approved' && membersMatch && (!entry.conversationId || entry.conversationId===cid);
   details.hidden=!approved;
   $('profileClass').textContent=approved?String(contact.class || 'उपलब्ध नहीं'):'';
   $('profileAdmission').textContent=approved?String(contact.admission_no || 'उपलब्ध नहीं'):'';
   status.textContent=approved?'✓ चैट अप्रूव्ड':confirmed?'चैट अप्रूव होने पर छात्र की जानकारी दिखेगी।':'अनुमति जाँचने के लिए कनेक्शन चाहिए।';
 },()=>{
   if(revision!==profileRevision)return;
   details.hidden=true;$('profileClass').textContent='';$('profileAdmission').textContent='';status.textContent='चैट की अनुमति जाँची नहीं जा सकी।';
 });
}
function closeProfile(fromPop=false){
 ++profileRevision;stopProfileApproval?.();stopProfileApproval=null;
 profileViewer.style.display='none';profileViewer.setAttribute('aria-hidden','true');
 $('profileDetails').hidden=true;$('profileClass').textContent='';$('profileAdmission').textContent='';
 profileOpener?.focus();profileOpener=null;
 const goBack=profileHistoryActive && !fromPop;
 profileHistoryActive=false;
 if(goBack){suppressChatPop=true;history.back();}
}

function openStatusTab(){if(statusTabScreen.style.display==='flex')return;renderStatuses();mainTab='status';statusTabScreen.style.display='flex';statusTabScreen.setAttribute('aria-hidden','false');document.querySelectorAll('[data-main-tab]').forEach(b=>b.classList.toggle('active',b.dataset.mainTab==='status'));try{history.pushState({pjmcStatusTab:true},'',location.href);statusTabHistoryActive=true;}catch(_){}}
function closeStatusTab(fromPop=false){statusTabScreen.style.display='none';statusTabScreen.setAttribute('aria-hidden','true');const back=statusTabHistoryActive&&!fromPop;statusTabHistoryActive=false;if(back){swallowStoryPop=true;history.back();}mainTab='chats';document.querySelectorAll('[data-main-tab]').forEach(b=>b.classList.toggle('active',b.dataset.mainTab==='chats'));}
document.querySelectorAll('[data-main-tab]').forEach(b=>b.addEventListener('click',()=>{const tab=b.dataset.mainTab;if(tab==='chats'){if(statusTabScreen.style.display==='flex')closeStatusTab();mainTab='chats';document.querySelectorAll('[data-main-tab]').forEach(x=>x.classList.toggle('active',x===b));return;}if(tab==='status'){openStatusTab();return;}if(tab==='calls'){showToast('Calls सुविधा अभी उपलब्ध नहीं है।');return;}}));
statusTabBack.onclick=()=>closeStatusTab();statusTabAdd.onclick=openStoryComposer;$('cameraStatusBtn').onclick=openStatusTab;
profileViewer.addEventListener('click',e=>{if(e.target===profileViewer)closeProfile();});document.getElementById('profileBack').onclick=()=>closeProfile();
function backFromEditor(pop){
 const imageOpen=imageEditor.style.display==='flex',videoOpen=mediaPreviewScreen.style.display==='flex';
 if(profileViewer.style.display==='flex'){closeProfile(pop);return true;}
 if(!imageOpen && !videoOpen){
   if(pop && !chatFind.hidden && chatHistoryActive && !history.state?.pjmcChat &&
      profileViewer.style.display!=='flex' && statusViewer.style.display!=='flex' && statusTabScreen.style.display!=='flex' && chatSettings.style.display!=='flex' && !suppressChatPop){
       history.pushState({pjmcChat:true,cid:activeConversationId},'',location.href);closeFind();return true;
   }
   return false;
 }
 if(imageOpen && textEditDialog.style.display==='flex'){closeTextDialog();}
 else if(imageOpen && photoCrop.active){cancelPhotoCrop();}
 else if(videoOpen && cropExport){cropExport.abort();}
 else if(videoOpen && videoCrop?.active){leaveVideoCrop();}
 else{if(imageOpen)closeImageEditor(pop);else closeMediaPreview(pop);return true;}
 if(pop)history.pushState(imageOpen?{pjmcImageEditor:true}:{pjmcMediaPreview:true},'',location.href);
 return true;
}
window.addEventListener('popstate',e=>{if(backFromEditor(true))e.stopImmediatePropagation();},true);
window.addEventListener('keydown',e=>{
 if(profileViewer.style.display==='flex' && e.key==='Tab'){e.preventDefault();$('profileBack').focus();}
 if(e.key==='Escape' && backFromEditor(false)){e.preventDefault();e.stopImmediatePropagation();}
},true);
window.addEventListener('popstate',e=>{if(imageEditor?.style.display==='flex'){closeImageEditor(true);return;}if(chatSettings?.style.display==='flex'){chatSettings.style.display='none';return;}if(skipNextTabPop){skipNextTabPop=false;return;}if(profileHistoryActive){closeProfile(true);return;}if(statusTabHistoryActive){closeStatusTab(true);return;}});

initEmojiPicker();
emojiBtn.onclick=()=>{emojiPicker.style.display=emojiPicker.style.display==='flex'?'none':'flex';};
micBtn.onclick=()=>mediaRecorder?stopVoiceRecording():startVoiceRecording();
recordingStop.onclick=()=>stopVoiceRecording();
attachBtn.onclick=(e)=>{e.preventDefault();attachmentSheet.style.display='flex';};
attachmentCancel.onclick=()=>attachmentSheet.style.display='none';
attachmentSheet.onclick=e=>{if(e.target===attachmentSheet)attachmentSheet.style.display='none';};
attachmentSheet.querySelectorAll('[data-pick]').forEach(b=>b.onclick=()=>{
 const k=b.dataset.pick;attachmentSheet.style.display='none';
 const defaultAccept='image/*,video/*,.pdf,.txt,.zip,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.mp3,.wav,.ogg,.m4a,.webm';
 if(k==='camera'){cameraInput.value='';try{cameraInput.click();}catch(err){showToast('Camera picker इस browser/WebView में उपलब्ध नहीं है।');}}
 else if(k==='gallery'){fileInput.value='';fileInput.accept='image/*,video/*';try{fileInput.click();}catch(err){showToast('Gallery खोलने के लिए browser permission जाँचें।');}}
 else if(k==='gif'){fileInput.value='';fileInput.accept='image/gif';try{fileInput.click();}catch(err){showToast('GIF picker नहीं खुला।');}}
 else if(k==='document'){fileInput.value='';fileInput.accept='.pdf,.txt,.zip,.doc,.docx,.xls,.xlsx,.ppt,.pptx';try{fileInput.click();}catch(err){showToast('Document picker नहीं खुला।');}}
 else if(k==='audio'){fileInput.value='';fileInput.accept='audio/*';try{fileInput.click();}catch(err){showToast('Audio picker नहीं खुला।');}}
 else if(k==='voice'){startVoiceRecording();}
});
// Gallery photos open in an editor/preview first. No AI restyle button is shown.
const imageEditor=$('imageEditor'),editCanvas=$('editCanvas'),editCtx=editCanvas.getContext('2d'),editorCaption=$('editorCaption'),editorHint=$('editorHint'),editorFileInfo=$('editorFileInfo');
let editorRecipient=null;
let editorImage=null,editorOriginalFile=null,editorDrawing=false,editorDrawEnabled=false,editorPointer=null,editorHistory=[];
const textEditDialog=$('textEditDialog'),photoTextInput=$('photoTextInput');
// Both the status list and an open chat can launch the same editor on mobile.
document.body.append(imageEditor,textEditDialog);
function editorSnapshot(pixels=true){
 let image=null;
 if(pixels){image=document.createElement('canvas');image.width=editCanvas.width;image.height=editCanvas.height;image.getContext('2d').drawImage(editCanvas,0,0);}
 if(editorHistory.length>=4){const old=editorHistory.shift().image;if(old)old.width=old.height=0;}
 editorHistory.push({image,labels:copyLabels(),picked,filter:photoFilter});$('editorUndo').disabled=false;
}
function clearEditorHistory(){
 for(const {image} of editorHistory)if(image)image.width=image.height=0;
 editorHistory=[];$('editorUndo').disabled=true;
}
function editorLoadImage(file){return new Promise((resolve,reject)=>{const img=new Image();const url=URL.createObjectURL(file);img.onload=()=>{URL.revokeObjectURL(url);resolve(img)};img.onerror=()=>{URL.revokeObjectURL(url);reject(new Error('फोटो खुल नहीं पाई।'))};img.src=url;});}
function drawEditorImage(img){const max=1800,scale=Math.min(1,max/Math.max(img.naturalWidth||img.width,img.naturalHeight||img.height));editCanvas.width=Math.max(1,Math.round((img.naturalWidth||img.width)*scale));editCanvas.height=Math.max(1,Math.round((img.naturalHeight||img.height)*scale));editCtx.clearRect(0,0,editCanvas.width,editCanvas.height);editCtx.drawImage(img,0,0,editCanvas.width,editCanvas.height);}
async function openImageEditor(file,storyTarget=null){
 if(!file||!file.type.startsWith('image/')){selectedFile=file;showFilePreview(file);return;}
 const target=storyTarget||currentRecipient();if(!target)return;
 try{editorOriginalFile=file;const image=await editorLoadImage(file);if((target.story?target.epoch!==storyEpoch:target.cid!==activeConversationId)||editorOriginalFile!==file)return;
 clearLabels();editorImage=image;editorRecipient=target;$('editorSend').disabled=false;$('editorSend').textContent=target.story?'स्टेटस में लगाएँ':target.name+' को भेजें ➤';$('editorSend').setAttribute('aria-label',target.name+' को फोटो भेजें');clearEditorHistory();editorDrawEnabled=false;cancelPhotoCrop();editorCaption.value=target.story?statusText.value:'';editorCaption.maxLength=target.story?200:2000;drawEditorImage(editorImage);editorFileInfo.textContent=Math.max(1,Math.round(file.size/1024))+' KB';editorHint.textContent='Crop, Rotate, Text और Draw उपलब्ध हैं।';imageEditor.style.display='flex';imageEditor.setAttribute('aria-hidden','false');refreshInk();try{history.pushState({pjmcImageEditor:true},'',location.href);}catch(_){}}
 catch(e){showToast(e.message||'Photo editor नहीं खुला।');}
}
function closeImageEditor(fromPop=false){if(imageEditor.style.display!=='flex')return;editorRecipient=null;editorImage=null;editorOriginalFile=null;clearLabels();clearEditorHistory();editCanvas.width=editCanvas.height=1;imageEditor.style.display='none';imageEditor.setAttribute('aria-hidden','true');editorDrawing=false;editorDrawEnabled=false;cancelPhotoCrop();closeTextDialog();if(!fromPop){suppressChatPop=true;try{history.back();}catch(_){suppressChatPop=false;}}}
function editorRotate(){editorSnapshot();const old=document.createElement('canvas');old.width=editCanvas.width;old.height=editCanvas.height;old.getContext('2d').drawImage(editCanvas,0,0);editCanvas.width=old.height;editCanvas.height=old.width;editCtx.save();editCtx.translate(editCanvas.width/2,editCanvas.height/2);editCtx.rotate(Math.PI/2);editCtx.drawImage(old,-old.width/2,-old.height/2);editCtx.restore();for(const l of labels){const x=l.x;l.x=old.height-l.y;l.y=x;l.angle+=Math.PI/2;}refreshInk();editorHint.textContent='फोटो 90° rotate हो गई।';}
// The selection is stored in source-image fractions. Resizing the preview never changes the export.
function createCropTool(stage, media, toolbar){
 const layer=document.createElement('div'),frame=document.createElement('div');
 layer.className='crop-layer';frame.className='crop-frame';layer.hidden=true;
 frame.tabIndex=0;frame.setAttribute('role','group');frame.setAttribute('aria-label','क्रॉप फ्रेम। तीर से खिसकाएँ।');
 layer.append(frame);stage.append(layer);
 for(const corner of ['nw','ne','sw','se']){
   const handle=document.createElement('i');handle.className='crop-handle '+corner;
   handle.dataset.corner=corner;frame.append(handle);
 }
 let rect={x:.1,y:.1,w:.8,h:.8},ratio=0,gesture=null,refresh=0;
 const clamp=(n,low,high)=>Math.min(high,Math.max(low,n));
 const size=()=>[media.videoWidth || media.width,media.videoHeight || media.height];
 function paint(){
   frame.style.left=rect.x*100+'%';frame.style.top=rect.y*100+'%';
   frame.style.width=rect.w*100+'%';frame.style.height=rect.h*100+'%';
 }
 function layout(){
   refresh=0;if(layer.hidden)return;
   const b=media.getBoundingClientRect(),s=stage.getBoundingClientRect(),[w,h]=size();
   if(!w || !h || !b.width || !b.height)return;
   const scale=Math.min(b.width/w,b.height/h),dw=w*scale,dh=h*scale;
   Object.assign(layer.style,{left:b.left-s.left+(b.width-dw)/2+'px',top:b.top-s.top+(b.height-dh)/2+'px',width:dw+'px',height:dh+'px'});
   paint();
 }
 function schedule(){if(!refresh)refresh=requestAnimationFrame(layout);}
 const observer=typeof ResizeObserver==='function'?new ResizeObserver(schedule):null;
 observer?.observe(stage);observer?.observe(media);window.addEventListener('resize',schedule);
 function preset(value){
   ratio=Number(value)||0;
   toolbar.querySelectorAll('[data-ratio]').forEach(b=>b.setAttribute('aria-pressed',String(Number(b.dataset.ratio)===ratio)));
   if(ratio){
     const [w,h]=size(),r=ratio*h/w;
     const rw=Math.min(.9,.9*r),rh=rw/r;
     rect={x:clamp(rect.x+rect.w/2-rw/2,0,1-rw),y:clamp(rect.y+rect.h/2-rh/2,0,1-rh),w:rw,h:rh};
   }
   paint();
 }
 function choose(e){const b=e.target.closest('[data-ratio]');if(b)preset(b.dataset.ratio);}
 toolbar.addEventListener('click',choose);
 frame.addEventListener('pointerdown',e=>{
   if(gesture || (e.pointerType==='mouse' && e.button!==0))return;
   const b=layer.getBoundingClientRect();
   if(!b.width || !b.height)return;
   gesture={id:e.pointerId,c:e.target.dataset.corner || '',x:e.clientX,y:e.clientY,b,rect:{...rect}};
   frame.setPointerCapture(e.pointerId);e.preventDefault();
 });
 function drag(e){
   if(!gesture || gesture.id!==e.pointerId)return;
   const {c,b,rect:start}=gesture,dx=(e.clientX-gesture.x)/b.width,dy=(e.clientY-gesture.y)/b.height;
   if(!c){rect.x=clamp(start.x+dx,0,1-start.w);rect.y=clamp(start.y+dy,0,1-start.h);}
   else{
     const left=c.endsWith('w'),top=c.startsWith('n'),ax=left?start.x+start.w:start.x,ay=top?start.y+start.h:start.y;
     const maxW=left?ax:1-ax,maxH=top?ay:1-ay;
     const minW=Math.min(maxW,32/b.width),minH=Math.min(maxH,32/b.height);
     let w=start.w+(left?-dx:dx),h=start.h+(top?-dy:dy);
     if(ratio){
       const r=ratio*b.height/b.width,max=Math.min(maxW,maxH*r),min=Math.min(max,Math.max(minW,minH*r));
       w=clamp(Math.abs(dx)*b.width>=Math.abs(dy)*b.height?w:h*r,min,max);h=w/r;
     }else{w=clamp(w,minW,maxW);h=clamp(h,minH,maxH);}
     rect={x:left?ax-w:ax,y:top?ay-h:ay,w,h};
   }
   paint();
 }
 frame.addEventListener('pointermove',drag);
 frame.addEventListener('pointerup',e=>{if(gesture?.id===e.pointerId){drag(e);gesture=null;}});
 for(const type of ['pointercancel','lostpointercapture'])frame.addEventListener(type,()=>{gesture=null;});
 frame.addEventListener('keydown',e=>{
   const d={ArrowLeft:[-1,0],ArrowRight:[1,0],ArrowUp:[0,-1],ArrowDown:[0,1]}[e.key];if(!d)return;
   const step=e.shiftKey ? .05 : .01;e.preventDefault();
   rect.x=clamp(rect.x+d[0]*step,0,1-rect.w);rect.y=clamp(rect.y+d[1]*step,0,1-rect.h);paint();
 });
 return {
   get active(){return !layer.hidden;},
   open(){rect={x:.1,y:.1,w:.8,h:.8};layer.hidden=false;toolbar.hidden=false;preset(0);layout();schedule();frame.focus({preventScroll:true});},
   close(){gesture=null;layer.hidden=true;toolbar.hidden=true;},
   pixels(){const [w,h]=size(),x=clamp(Math.round(rect.x*w),0,w-1),y=clamp(Math.round(rect.y*h),0,h-1);
     return {x,y,w:clamp(Math.round((rect.x+rect.w)*w)-x,1,w-x),h:clamp(Math.round((rect.y+rect.h)*h)-y,1,h-y)};},
   destroy(){observer?.disconnect();window.removeEventListener('resize',schedule);toolbar.removeEventListener('click',choose);cancelAnimationFrame(refresh);toolbar.hidden=true;layer.remove();}
 };
}
const photoCrop=createCropTool(editCanvas.parentElement,editCanvas,$('photoCropTools'));
function syncPhotoCrop(){
 if(photoCrop.active)$('decorTools').hidden=true;refreshInk();
 const active=photoCrop.active;
 $('editorCrop').textContent=active?'✓':'⛶';$('editorCrop').setAttribute('aria-pressed',String(active));
 $('editorCrop').title=active?'क्रॉप लागू करें':'क्रॉप करें';
 for(const id of ['editorRotate','editorText','editorDraw','editorDecor'])$(id).disabled=active;
}
function cancelPhotoCrop(){photoCrop.close();syncPhotoCrop();}
function editorCrop(){
 if(!photoCrop.active){
   editorDrawEnabled=false;editCanvas.style.cursor='default';$('editorDraw').style.background='';
   photoCrop.open();syncPhotoCrop();editorHint.textContent='फ्रेम खिसकाएँ या कोने खींचें।';return;
 }
 const {x,y,w,h}=photoCrop.pixels(),tmp=document.createElement('canvas');
 tmp.width=w;tmp.height=h;tmp.getContext('2d').drawImage(editCanvas,x,y,w,h,0,0,w,h);
 editorSnapshot();editCanvas.width=w;editCanvas.height=h;editCtx.drawImage(tmp,0,0);for(const l of labels){l.x-=x;l.y-=y;}refreshInk();
 cancelPhotoCrop();editorHint.textContent='क्रॉप लागू हो गया।';
}
$('photoCropCancel').onclick=()=>{cancelPhotoCrop();editorHint.textContent='क्रॉप रद्द किया गया।';};
$('photoCropApply').onclick=editorCrop;

const photoTextSize=$('photoTextSize'),photoTextSizeNumber=$('photoTextSizeNumber'),photoTextSizeValue=$('photoTextSizeValue'),photoTextColor=$('photoTextColor'),photoTextFont=$('photoTextFont');
function setPhotoTextSize(v){let n=Number(v);if(!Number.isFinite(n))n=48;n=Math.max(8,Math.min(1000,Math.round(n)));photoTextSize.value=String(n);photoTextSizeNumber.value=String(n);photoTextSizeValue.textContent=String(n);}
photoTextSize.addEventListener('input',()=>setPhotoTextSize(photoTextSize.value));photoTextSizeNumber.addEventListener('input',()=>{if(photoTextSizeNumber.value!=='')setPhotoTextSize(photoTextSizeNumber.value);});
// The photo and freehand strokes stay on the base canvas. Typeset each text layer
// with the same canvas routine for hit testing, preview and JPEG export.
const inkLayer=$('photoInk'),inkCtx=inkLayer.getContext('2d'),layerTools=$('layerTools');
let labels=[],picked=null,editingLabel=null,labelSerial=0,inkFrame=0,transform=null;
const fingers=new Map();
const fontFor=l=>'bold '+l.size+'px "'+l.font+'"';
const copyLabels=()=>labels.map(l=>({...l}));
function textLayout(c,l){
 c.font=fontFor(l);
 const max=l.wrap,lines=[];
 for(const paragraph of l.text.split('\n')){
   let line='';
   for(const char of Array.from(paragraph)){
     if(line && c.measureText(line+char).width>max){lines.push(line);line='';}
     line+=char;
   }
   lines.push(line);
 }
 return {lines,w:Math.max(1,...lines.map(t=>c.measureText(t).width)),h:lines.length*l.size*1.24};
}
function renderLabels(c,selected=false){
 for(const l of labels){
   c.save();c.translate(l.x,l.y);c.rotate(l.angle);
   const {lines,w,h}=textLayout(c,l);c.textAlign='center';c.textBaseline='middle';c.lineJoin='round';
   c.strokeStyle='rgba(10,18,32,.82)';c.lineWidth=Math.max(1,l.size*.087);c.fillStyle=l.color;
   lines.forEach((t,i)=>{const y=(i+.5)*l.size*1.24-h/2;c.strokeText(t,0,y);c.fillText(t,0,y);});
   if(selected && l.id===picked && !photoCrop.active && !editorDrawEnabled){
     const scale=editCanvas.width/Math.max(1,inkLayer.clientWidth);c.strokeStyle='#c5e6ff';c.lineWidth=scale;c.setLineDash([4*scale,3*scale]);
     c.strokeRect(-w/2-4*scale,-h/2-3*scale,w+8*scale,h+6*scale);
   }
   c.restore();
 }
}
function refreshInk(){
 if(inkFrame)return;
 inkFrame=requestAnimationFrame(()=>{
   inkFrame=0;if(imageEditor.style.display!=='flex')return;
   const b=editCanvas.getBoundingClientRect(),s=editCanvas.parentElement.getBoundingClientRect();
   const scale=Math.min(b.width/editCanvas.width,b.height/editCanvas.height),w=editCanvas.width*scale,h=editCanvas.height*scale;
   Object.assign(inkLayer.style,{left:b.left-s.left+(b.width-w)/2+'px',top:b.top-s.top+(b.height-h)/2+'px',width:w+'px',height:h+'px',pointerEvents:photoCrop.active||editorDrawEnabled?'none':'auto'});
   if(inkLayer.width!==editCanvas.width)inkLayer.width=editCanvas.width;
   if(inkLayer.height!==editCanvas.height)inkLayer.height=editCanvas.height;
   inkCtx.clearRect(0,0,inkLayer.width,inkLayer.height);renderLabels(inkCtx,true);
   layerTools.hidden=!picked || photoCrop.active || editorDrawEnabled;
 });
}
if(window.ResizeObserver){const o=new ResizeObserver(refreshInk);o.observe(editCanvas);o.observe(editCanvas.parentElement);}window.addEventListener('resize',refreshInk);
const activeLabel=()=>labels.find(l=>l.id===picked);
let photoFilter='none';
const colorFilters={none:'none',mono:'grayscale(1)',warm:'sepia(.3) saturate(1.25)',cool:'saturate(.86) hue-rotate(12deg)'};
function applyPhotoFilter(v){photoFilter=Object.prototype.hasOwnProperty.call(colorFilters,v)?v:'none';editCanvas.style.filter=colorFilters[photoFilter];$('photoFilter').value=photoFilter;}
$('photoFilter').hidden=!('filter' in editCtx);
$('photoFilter').onchange=e=>{editorSnapshot(false);applyPhotoFilter(e.target.value);};
$('editorDecor').onclick=()=>{$('decorTools').hidden=!$('decorTools').hidden;refreshInk();};
$('stickerKeys').onclick=e=>{
 const t=e.target.closest('[data-sticker]')?.dataset.sticker;if(!t)return;
 editorSnapshot(false);picked=++labelSerial;labels.push({id:picked,text:t,font:'sans-serif',color:'#fff',size:Math.max(16,editCanvas.width*.14),wrap:editCanvas.width,x:editCanvas.width/2,y:editCanvas.height/2,angle:0});
 editorDrawEnabled=false;$('editorDraw').style.background='';$('decorTools').hidden=true;refreshInk();
};
function clearLabels(){applyPhotoFilter('none');$('decorTools').hidden=true;labels=[];picked=null;editingLabel=null;transform=null;fingers.clear();layerTools.hidden=true;refreshInk();}
function labelPoint(e){const b=inkLayer.getBoundingClientRect();return {x:(e.clientX-b.left)*inkLayer.width/b.width,y:(e.clientY-b.top)*inkLayer.height/b.height};}
function hitLabel(p){
 for(const l of [...labels].reverse()){
   const {w,h}=textLayout(inkCtx,l),dx=p.x-l.x,dy=p.y-l.y,cos=Math.cos(l.angle),sin=Math.sin(l.angle);
   const pad=10*inkLayer.width/Math.max(1,inkLayer.clientWidth);
   if(Math.abs(dx*cos+dy*sin)<=w/2+pad && Math.abs(dy*cos-dx*sin)<=h/2+pad)return l;
 }return null;
}
function anchors(){
 const [a,b]=fingers.values();return b?{x:(a.x+b.x)/2,y:(a.y+b.y)/2,dist:Math.hypot(a.x-b.x,a.y-b.y),angle:Math.atan2(b.y-a.y,b.x-a.x)}:{...a,dist:0,angle:0};
}
function beginTransform(){const l=activeLabel();transform=l&&fingers.size?{anchor:anchors(),label:{...l}}:null;}
function sizeLabel(l,orig,scale){l.size=Math.max(8,Math.min(1000,orig.size*scale));l.wrap=orig.wrap*l.size/orig.size;}
inkLayer.addEventListener('pointerdown',e=>{
 if(photoCrop.active || editorDrawEnabled || fingers.size>=2 || (e.pointerType==='mouse'&&e.button!==0))return;
 const p=labelPoint(e);
 if(!fingers.size){picked=hitLabel(p)?.id||null;refreshInk();if(!picked)return;editorSnapshot(false);}
 e.preventDefault();inkLayer.setPointerCapture(e.pointerId);fingers.set(e.pointerId,p);beginTransform();
});
inkLayer.addEventListener('pointermove',e=>{
 if(!transform || !fingers.has(e.pointerId))return;
 fingers.set(e.pointerId,labelPoint(e));const a=anchors(),b=transform.anchor,o=transform.label,l=activeLabel();if(!l)return;
 let factor=1,angle=0;
 if(fingers.size===2 && b.dist>0){sizeLabel(l,o,a.dist/b.dist);factor=l.size/o.size;angle=a.angle-b.angle;l.angle=o.angle+angle;}
 const dx=o.x-b.x,dy=o.y-b.y;
 l.x=Math.max(0,Math.min(editCanvas.width,a.x+factor*(dx*Math.cos(angle)-dy*Math.sin(angle))));
 l.y=Math.max(0,Math.min(editCanvas.height,a.y+factor*(dx*Math.sin(angle)+dy*Math.cos(angle))));
 refreshInk();
});
for(const event of ['pointerup','pointercancel','lostpointercapture'])inkLayer.addEventListener(event,e=>{if(fingers.delete(e.pointerId))beginTransform();});
function openLabelDialog(l){
 editingLabel=l?.id??null;textEditDialog.style.display='flex';textEditDialog.setAttribute('aria-hidden','false');
 photoTextInput.value=l?.text||'';photoTextFont.value=l?.font||'Arial';photoTextColor.value=l?.color||'#ffffff';
 setPhotoTextSize(l?.size||Math.max(8,Math.round(editCanvas.width*.075)));photoTextInput.focus();
}
function editorAddText(){openLabelDialog(null);}
function closeTextDialog(){editingLabel=null;textEditDialog.style.display='none';textEditDialog.setAttribute('aria-hidden','true');}
$('photoTextCancel').onclick=closeTextDialog;textEditDialog.onclick=e=>{if(e.target===textEditDialog)closeTextDialog();};
$('photoTextApply').onclick=()=>{
 const t=photoTextInput.value.trim();if(!t){photoTextInput.focus();return;}
 editorSnapshot(false);
 const l=labels.find(x=>x.id===editingLabel)||{id:++labelSerial,x:editCanvas.width/2,y:editCanvas.height/2,angle:0,wrap:editCanvas.width*.86,size:Math.max(8,Number(photoTextSize.value))};
 if(!labels.includes(l))labels.push(l);
 const n=Number(photoTextSize.value);sizeLabel(l,{...l},n/l.size);
 Object.assign(l,{text:t,font:photoTextFont.value,color:photoTextColor.value});picked=l.id;editorDrawEnabled=false;
 $('editorDraw').style.background='';closeTextDialog();editorHint.textContent='एक उँगली से खिसकाएँ। दो उँगलियों से आकार बदलें या घुमाएँ।';refreshInk();
};
layerTools.addEventListener('click',e=>{
 const action=e.target.closest('[data-label]')?.dataset.label,l=activeLabel();if(!action||!l)return;
 if(action==='edit'){openLabelDialog(l);return;}
 editorSnapshot(false);
 if(action==='delete'){labels=labels.filter(x=>x.id!==l.id);picked=null;}else sizeLabel(l,{...l},action==='bigger'?1.12:1/1.12);
 refreshInk();
});
inkLayer.addEventListener('dblclick',e=>{const l=hitLabel(labelPoint(e));if(l)openLabelDialog(l);});
function editedPhotoCanvas(){const out=document.createElement('canvas');out.width=editCanvas.width;out.height=editCanvas.height;const c=out.getContext('2d');c.save();if('filter' in c)c.filter=colorFilters[photoFilter];c.drawImage(editCanvas,0,0);c.restore();renderLabels(c);return out;}

function editorUndo(){
 if(photoCrop.active)cancelPhotoCrop();
 const previous=editorHistory.pop();if(!previous)return;
 if(previous.image){editCanvas.width=previous.image.width;editCanvas.height=previous.image.height;editCtx.drawImage(previous.image,0,0);previous.image.width=previous.image.height=0;}
 labels=previous.labels;picked=previous.picked;applyPhotoFilter(previous.filter);refreshInk();
 $('editorUndo').disabled=!editorHistory.length;editorHint.textContent='पिछला बदलाव हटा दिया गया।';
}
$('editorUndo').onclick=editorUndo;
$('editorClose').onclick=()=>closeImageEditor();$('editorRotate').onclick=editorRotate;$('editorCrop').onclick=editorCrop;$('editorText').onclick=editorAddText;$('editorReset').onclick=()=>{if(editorImage){editorSnapshot();clearLabels();drawEditorImage(editorImage);cancelPhotoCrop();editorHint.textContent='Original photo वापस आ गई।';}};$('editorDraw').onclick=()=>{editorDrawEnabled=!editorDrawEnabled;refreshInk();editCanvas.style.cursor=editorDrawEnabled?'crosshair':'default';$('editorDraw').style.background=editorDrawEnabled?'#147d51':'#171d20';editorHint.textContent=editorDrawEnabled?'फोटो पर उंगली/माउस से draw करें।':'Draw बंद है।';};
function editorPoint(e){const r=editCanvas.getBoundingClientRect();return{x:(e.clientX-r.left)*editCanvas.width/r.width,y:(e.clientY-r.top)*editCanvas.height/r.height};}
editCanvas.addEventListener('pointerdown',e=>{if(!editorDrawEnabled||photoCrop.active)return;editorDrawing=true;editorPointer=editorPoint(e);editCanvas.setPointerCapture?.(e.pointerId);editorSnapshot();});editCanvas.addEventListener('pointermove',e=>{if(!editorDrawing||!editorDrawEnabled)return;const p=editorPoint(e);editCtx.strokeStyle='#ffdc45';editCtx.lineWidth=Math.max(4,editCanvas.width*.006);editCtx.lineCap='round';editCtx.beginPath();editCtx.moveTo(editorPointer.x,editorPointer.y);editCtx.lineTo(p.x,p.y);editCtx.stroke();editorPointer=p;});['pointerup','pointercancel','pointerleave'].forEach(ev=>editCanvas.addEventListener(ev,()=>{editorDrawing=false;editorPointer=null;}));
$('editorSend').onclick=()=>{
 const target=editorRecipient,original=editorOriginalFile,caption=editorCaption.value.trim(),reply=replyTarget;
 if(!target || (target.story?target.epoch!==storyEpoch:target.cid!==activeConversationId) || $('editorSend').disabled)return;
 if(photoCrop.active){try{editorCrop();}catch(_){showToast('क्रॉप लागू नहीं हुआ। फोटो फिर से चुनें।');return;}}
 $('editorSend').disabled=true;
 const output=editedPhotoCanvas();
 output.toBlob(blob=>{
   output.width=output.height=0;
   if(editorRecipient!==target)return;
   $('editorSend').disabled=false;
   if(!blob){showToast('फोटो तैयार नहीं हुई।');return;}
   const file=new File([blob],(original?.name||'photo').replace(/\.[^.]+$/,'')+'_edited.jpg',{type:'image/jpeg'});
   if(target.story){if(file.size>5*1024*1024){showToast('स्टेटस फोटो की सीमा 5 MB है।');return;}statusText.value=caption;setStoryMedia(file);closeImageEditor();return;}
   if(queueAttachment(target,file,caption,reply)){fileInput.value='';cameraInput.value='';closeImageEditor();}
 },'image/jpeg',.92);
};
function showFilePreview(file){selectedFile=file;const url=file.type.startsWith('image/')?URL.createObjectURL(file):'';filePreview.style.display='block';filePreview.innerHTML=`<div class="fp-box">${url?`<img src="${url}" alt="">`:`<div style="font-size:26px">📎</div>`}<div style="min-width:0;flex:1"><b style="display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${esc(file.name)}</b><span>${Math.max(1,Math.round(file.size/1024))} KB</span></div><button id="removeFile">×</button></div>`;document.getElementById('removeFile').onclick=clearSelectedFile;send.disabled=false;}
fileInput.onchange=()=>{const f=fileInput.files?.[0];fileInput.accept='image/*,video/*,.pdf,.txt,.zip,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.mp3,.wav,.ogg,.m4a,.webm';if(f)chooseFile(f);};
cameraInput.onchange=()=>{const f=cameraInput.files?.[0];if(f)chooseFile(f);};
wallpaperInput.onchange=()=>{const f=wallpaperInput.files?.[0];if(!f||!activeConversationId||!me)return;if(f.size>8*1024*1024){showToast('Wallpaper 8 MB से छोटा रखें।');return;}const reader=new FileReader();reader.onload=()=>{try{localStorage.setItem('pjmc_wallpaper_'+me.uid+'_'+activeConversationId,String(reader.result));applyChatWallpaper();showToast('इस chat का wallpaper save हो गया।');}catch(e){showToast('Wallpaper save नहीं हुआ; storage full हो सकती है।');}};reader.readAsDataURL(f);};
function applyChatWallpaper(){if(!activeConversationId||!me)return;const key='pjmc_wallpaper_'+me.uid+'_'+activeConversationId;const data=localStorage.getItem(key);messages.classList.toggle('wallpaper-custom',!!data);messages.style.backgroundImage=data?`linear-gradient(rgba(239,234,226,.30),rgba(239,234,226,.30)),url("${data}")`:'';}
let chatSettingsHistoryActive=false;
function openChatSettings(){if(chatSettings.style.display==='flex')return;chatSettings.style.display='flex';chatSettings.setAttribute('aria-hidden','false');try{history.pushState({pjmcChatSettings:true},'',location.href);chatSettingsHistoryActive=true;}catch(_){}}
function closeChatSettings(fromPop=false){if(chatSettings.style.display!=='flex')return;chatSettings.style.display='none';chatSettings.setAttribute('aria-hidden','true');if(chatSettingsHistoryActive&&!fromPop){suppressChatPop=true;try{history.back();}catch(_){suppressChatPop=false;}return;}chatSettingsHistoryActive=false;}
$('chooseWallpaper').onclick=()=>{closeChatSettings();wallpaperInput.value='';wallpaperInput.click();};$('resetWallpaper').onclick=()=>{if(activeConversationId&&me)localStorage.removeItem('pjmc_wallpaper_'+me.uid+'_'+activeConversationId);applyChatWallpaper();closeChatSettings();showToast('Default wallpaper लगाया गया।');};$('openClearChat').onclick=()=>{closeChatSettings();clearActions.style.display='flex';try{history.pushState({pjmcClearConfirm:true},'',location.href);window.pjmcClearHistoryActive=true;}catch(_){}};$('closeChatSettings').onclick=()=>closeChatSettings();
const chatSettings=$('chatSettings');chatSettings.addEventListener('click',e=>{if(e.target===chatSettings)closeChatSettings();});
const mediaPreviewScreen=$('mediaPreviewScreen'),mediaPreviewStage=$('mediaPreviewStage'),mediaPreviewCaption=$('mediaPreviewCaption');
let previewMediaFile=null,previewMediaUrl='',previewRecipient=null;
function videoCropFormat(){
 if(!window.MediaRecorder || !MediaRecorder.isTypeSupported || !HTMLCanvasElement.prototype.captureStream ||
    !(window.AudioContext || window.webkitAudioContext))return '';
 return ['video/webm;codecs=vp8,opus','video/mp4','video/webm'].find(m=>MediaRecorder.isTypeSupported(m)) || '';
}
async function exportCroppedVideo(file,rect,format,signal,onProgress){
 const audio=new (window.AudioContext || window.webkitAudioContext)();
 const source=document.createElement('video'),canvas=document.createElement('canvas');
 const url=URL.createObjectURL(file),chunks=[];
 let stream,trackDest,recorder,mediaSource,frameId=0,timer=0,total=0,endRecording=false;
 const scale=Math.min(1,1280/Math.max(rect.w,rect.h));
 canvas.width=Math.max(2,2*Math.round(rect.w*scale/2));canvas.height=Math.max(2,2*Math.round(rect.h*scale/2));
 const ctx=canvas.getContext('2d',{alpha:false});
 const abortError=()=>new DOMException('क्रॉप रद्द किया गया।','AbortError');
 return new Promise((resolve,reject)=>{
   let done=false,lastTime=-1,lastProgress=performance.now();
   function finish(error,result){
     if(done)return;done=true;
     clearInterval(timer);cancelAnimationFrame(frameId);
     signal.removeEventListener('abort',abort);document.removeEventListener('visibilitychange',visibility);
     source.onloadeddata=source.onended=source.onerror=null;
     if(recorder){
       recorder.onstop=recorder.ondataavailable=recorder.onerror=null;
       if(recorder.state!=='inactive'){try{recorder.stop();}catch(_){}}
     }
     source.pause();stream?.getTracks().forEach(t=>t.stop());trackDest?.stream.getTracks().forEach(t=>t.stop());
     mediaSource?.disconnect();trackDest?.disconnect();audio.close().catch(()=>{});
     source.removeAttribute('src');source.load();URL.revokeObjectURL(url);
     if(error)reject(error);else resolve(result);
   }
   function abort(){finish(abortError());}
   function visibility(){if(document.hidden)finish(new Error('क्रॉप रुक गया। यह स्क्रीन खुली रखकर फिर कोशिश करें।'));}
   function draw(){ctx.drawImage(source,rect.x,rect.y,rect.w,rect.h,0,0,canvas.width,canvas.height);}
   function render(){if(done || endRecording)return;try{draw();frameId=requestAnimationFrame(render);}catch(e){finish(e);}}
   source.playsInline=true;source.preload='auto';source.loop=false;
   source.onerror=()=>finish(new Error('यह वीडियो इस डिवाइस पर पढ़ा नहीं जा सका।'));
   source.onended=()=>{if(!done && recorder?.state==='recording'){endRecording=true;recorder.stop();}};
   signal.addEventListener('abort',abort,{once:true});document.addEventListener('visibilitychange',visibility);
   if(signal.aborted){abort();return;}
   // Resume from the Apply/Send gesture, before waiting for the decoder to become ready.
   audio.resume().catch(e=>finish(e));
   source.onloadeddata=()=>{
     if(done || recorder)return;
     try{
       stream=canvas.captureStream(30);
       mediaSource=audio.createMediaElementSource(source);trackDest=audio.createMediaStreamDestination();
       mediaSource.connect(trackDest);for(const t of trackDest.stream.getAudioTracks())stream.addTrack(t);
       recorder=new MediaRecorder(stream,{mimeType:format,videoBitsPerSecond:2200000,audioBitsPerSecond:96000});
       recorder.ondataavailable=e=>{
         if(done || !e.data.size)return;
         total+=e.data.size;
         if(total>30*1024*1024){finish(new Error('क्रॉप की फ़ाइल 30 MB से बड़ी है। छोटा वीडियो चुनें।'));return;}
         chunks.push(e.data);
       };
       recorder.onerror=()=>finish(new Error('वीडियो तैयार नहीं हो पाया।'));
       recorder.onstop=()=>{
         if(done)return;
         if(!endRecording || !chunks.length){finish(new Error('वीडियो पूरा रिकॉर्ड नहीं हुआ।'));return;}
         const type=(recorder.mimeType || format).split(';')[0],ext=type==='video/mp4'?'mp4':'webm';
         finish(null,new File(chunks,(file.name || 'video').replace(/\.[^.]+$/,'')+'_crop.'+ext,{type}));
       };
       draw();recorder.start(500);render();
     }catch(e){finish(e);}
   };
   timer=setInterval(()=>{
     if(source.currentTime!==lastTime){lastTime=source.currentTime;lastProgress=performance.now();
       onProgress(Number.isFinite(source.duration)&&source.duration>0?Math.min(99,Math.floor(100*lastTime/source.duration)):null);
     }else if(performance.now()-lastProgress>16000){finish(new Error('वीडियो तैयार होना रुक गया। फिर कोशिश करें।'));}
   },300);
   source.src=url;source.load();
   source.play().catch(()=>finish(new Error('यह वीडियो यहाँ क्रॉप नहीं हो पाया। फिर कोशिश करें या मूल वीडियो भेजें।')));
 });
}
let videoCrop=null,originalVideo=null,cropExport=null;
const videoBar=$('videoActions'),videoTools=$('videoCropTools'),videoStatus=$('videoCropStatus');
function mountVideo(file){
 const old=mediaPreviewStage.querySelector('video');
 videoCrop?.destroy();videoCrop=null;
 if(old){old.pause();old.removeAttribute('src');old.load();}
 if(previewMediaUrl)URL.revokeObjectURL(previewMediaUrl);
 previewMediaUrl=URL.createObjectURL(file);previewMediaFile=file;mediaPreviewStage.replaceChildren();
 const video=document.createElement('video');video.controls=true;video.playsInline=true;video.preload='auto';
 mediaPreviewStage.append(video);videoBar.hidden=false;
 const capability=videoCropFormat();
 const cropButton=$('videoCropStart');cropButton.hidden=!capability;cropButton.disabled=true;
 $('videoOriginal').hidden=file===originalVideo;$('videoExportCancel').hidden=true;
 videoStatus.textContent=!capability?'इस डिवाइस में वीडियो क्रॉप उपलब्ध नहीं है। मूल वीडियो भेज सकते हैं।':
   file!==originalVideo?'क्रॉप तैयार है। चलाकर देखें और भेजें।':'';
 video.addEventListener('loadeddata',()=>{cropButton.disabled=!video.videoWidth;},{once:true});
 video.addEventListener('error',()=>{cropButton.disabled=true;videoStatus.textContent='यह वीडियो यहाँ चल नहीं पाया। मूल फ़ाइल भेज सकते हैं।';});
 videoCrop=createCropTool(mediaPreviewStage,video,videoTools);
 video.src=previewMediaUrl;
 $('mediaPreviewInfo').textContent=file.name+' · '+Math.max(1,Math.round(file.size/1024))+' KB';
}
function leaveVideoCrop(){
 videoCrop?.close();const video=mediaPreviewStage.querySelector('video');if(video)video.controls=true;
 $('videoCropStart').hidden=!videoCropFormat();$('videoOriginal').hidden=previewMediaFile===originalVideo;
 videoStatus.textContent='';
}
$('videoCropStart').onclick=()=>{
 const video=mediaPreviewStage.querySelector('video');if(!video?.videoWidth || cropExport)return;
 video.pause();video.controls=false;videoCrop.open();$('videoCropStart').hidden=true;$('videoOriginal').hidden=true;
 videoStatus.textContent='फ्रेम खिसकाएँ या कोने खींचें।';
};
$('videoCropCancel').onclick=leaveVideoCrop;
$('videoOriginal').onclick=()=>{if(originalVideo && !cropExport)mountVideo(originalVideo);};
$('videoExportCancel').onclick=()=>cropExport?.abort();
async function applyVideoCrop(){
 if(!videoCrop?.active || cropExport)return false;
 const job=new AbortController(),file=previewMediaFile,selection=videoCrop.pixels();cropExport=job;
 videoTools.inert=true;videoTools.hidden=true;mediaPreviewStage.inert=true;
 $('videoExportCancel').hidden=false;$('mediaPreviewSend').disabled=true;
 const progress=p=>{videoStatus.textContent='वीडियो तैयार हो रहा है'+(p===null?'…':' · '+p+'%');};
 progress(0);
 try{
   const result=await exportCroppedVideo(file,selection,videoCropFormat(),job.signal,progress);
   if(job!==cropExport || job.signal.aborted || previewMediaFile!==file)return false;
   mountVideo(result);return true;
 }catch(e){
   if(job===cropExport){videoTools.hidden=false;videoStatus.textContent=e.name==='AbortError'?'क्रॉप रोक दिया गया।':(e.message || 'क्रॉप पूरा नहीं हुआ।');}
   return false;
 }finally{
   if(job===cropExport){cropExport=null;videoTools.inert=false;mediaPreviewStage.inert=false;$('mediaPreviewSend').disabled=false;$('videoExportCancel').hidden=true;}
 }
}
$('videoCropApply').onclick=applyVideoCrop;
window.addEventListener('pagehide',()=>cropExport?.abort());

function openMediaPreview(file){
 previewRecipient=currentRecipient();if(!previewRecipient)return;
 $('mediaPreviewSend').textContent=previewRecipient.name+' को भेजें ➤';
 previewMediaFile=file;
 if(previewMediaUrl){URL.revokeObjectURL(previewMediaUrl);previewMediaUrl='';}
 $('mediaPreviewSend').disabled=false;
 $('mediaPreviewTitle').textContent=file.type.startsWith('video/')?'Video preview':'File preview';
 $('mediaPreviewInfo').textContent=(file.name||'Attachment')+' · '+Math.max(1,Math.round(file.size/1024))+' KB';
 mediaPreviewCaption.value='';
 if(file.type.startsWith('video/')){originalVideo=file;mountVideo(file);}
 else mediaPreviewStage.innerHTML=`<div class="document-preview"><div class="doc-icon">${file.type.startsWith('audio/')?'🎧':'📎'}</div><b>${esc(file.name||'Attachment')}</b><span>${esc(file.type||'File')}</span></div>`;
 mediaPreviewScreen.style.display='flex';mediaPreviewScreen.setAttribute('aria-hidden','false');
 try{history.pushState({pjmcMediaPreview:true},'',location.href);}catch(_){}
}
function closeMediaPreview(fromPop=false){
 if(mediaPreviewScreen.style.display!=='flex')return;
 mediaPreviewScreen.style.display='none';mediaPreviewScreen.setAttribute('aria-hidden','true');
 const pending=cropExport;cropExport=null;pending?.abort();videoCrop?.destroy();videoCrop=null;originalVideo=null;
 videoBar.hidden=true;videoTools.hidden=true;videoTools.inert=false;mediaPreviewStage.inert=false;
 const v=mediaPreviewStage.querySelector('video');if(v){v.pause();v.removeAttribute('src');v.load();}
 mediaPreviewStage.innerHTML='';
 if(previewMediaUrl){URL.revokeObjectURL(previewMediaUrl);previewMediaUrl='';}
 previewMediaFile=null;previewRecipient=null;
 if(!fromPop){suppressChatPop=true;try{history.back();}catch(_){suppressChatPop=false;}}
}
$('mediaPreviewClose').onclick=()=>closeMediaPreview();
mediaPreviewScreen.addEventListener('click',e=>{if(e.target===mediaPreviewScreen)closeMediaPreview();});
$('mediaPreviewSend').onclick=async()=>{
 if(cropExport || (videoCrop?.active && !(await applyVideoCrop())))return;
 if(queueAttachment(previewRecipient,previewMediaFile,mediaPreviewCaption.value.trim(),replyTarget))closeMediaPreview();
};
function chooseFile(file){
 if(!file)return;
 if(file.size>30*1024*1024){showToast('File अधिकतम 30 MB रखें।');return;}
 if(file.type.startsWith('image/')){openImageEditor(file);return;}
 openMediaPreview(file);
}


const reportDialog=$('messageReportDialog'),reportForm=$('messageReportForm');
let complaintTarget=null,reportSourceCid=null;
function dismissReport(){reportDialog.close();complaintTarget=null;}
$('actionReport').onclick=()=>{
 const m=currentMessageForAction;
 if(!activeConversationId||!me||!m||reportSourceCid!==activeConversationId||m.senderUid===me.uid||m.deletedForEveryone)return;
 complaintTarget={cid:activeConversationId,mid:m.id};
 messageActions.style.display='none';reportForm.reset();$('reportFeedback').textContent='';
 $('reportExcerpt').textContent=String(m.text||m.fileName||'मीडिया मैसेज').slice(0,200);
 $('reportNote').required=false;$('reportSend').disabled=false;reportDialog.showModal();$('reportReason').focus();
};
$('reportCancel').onclick=dismissReport;
reportDialog.addEventListener('close',()=>{complaintTarget=null;});
$('reportReason').onchange=()=>{$('reportNote').required=$('reportReason').value==='other';};
reportForm.onsubmit=async e=>{
 e.preventDefault();const target=complaintTarget;if(!target||!me||$('reportSend').disabled)return;
 const category=$('reportReason').value,note=$('reportNote').value.trim();
 if(!category||(!note&&category==='other')){$('reportFeedback').textContent='कारण चुनें और ज़रूरी विवरण लिखें।';return;}
 $('reportSend').disabled=true;$('reportFeedback').textContent='रिपोर्ट भेज रहे हैं…';
 try{
   const token=await me.getIdToken();
   const response=await fetch('?action=report_message',{method:'POST',credentials:'same-origin',cache:'no-store',
     headers:{'Content-Type':'application/json','X-PJMC-Report':$('reportToken').content},
     body:JSON.stringify({...target,category,note,token})});
   const data=await response.json().catch(()=>({message:'छात्र चैट फिर से खोलें।'}));
   if(!response.ok||!data.ok)throw new Error(data.message||'रिपोर्ट नहीं पहुँची। फिर कोशिश करें।');
   if(complaintTarget===target){dismissReport();showToast(data.message);}
 }catch(err){if(complaintTarget===target)$('reportFeedback').textContent=err.message||'कनेक्शन जाँचकर फिर कोशिश करें।';}
 finally{if(complaintTarget===target)$('reportSend').disabled=false;}
};

actionCancel.onclick=()=>messageActions.style.display='none';
actionReact.onclick=()=>{if(currentMessageForAction)openReactionPicker(currentMessageForAction);};
actionForward.onclick=()=>{if(currentMessageForAction)openForwardPicker();};
actionStar.onclick=legacyToggleStar;actionPin.onclick=legacyTogglePin;actionEdit.onclick=legacyEditMessage;
reactionPicker.addEventListener('click',e=>{const b=e.target.closest('[data-reaction]');if(b)saveReaction(b.dataset.reaction);if(e.target===reactionPicker)closeReactionPicker();});
forwardClose.onclick=()=>forwardOverlay.style.display='none';forwardOverlay.onclick=e=>{if(e.target===forwardOverlay)forwardOverlay.style.display='none';};forwardSearch.oninput=()=>{if(cachedForwardDestinations.length)renderForwardDestinations(cachedForwardDestinations);};

messageActions.onclick=e=>{if(e.target===messageActions)messageActions.style.display='none';};
actionReply.onclick=()=>{if(currentMessageForAction)startReply(currentMessageForAction);};
actionDeleteMe.onclick=async()=>{
 if(!currentMessageForAction)return;
 try{
  await setDoc(doc(db,'messages_state',activeConversationId+'__'+currentMessageForAction.id+'__'+me.uid),
    {cid:activeConversationId,messageId:currentMessageForAction.id,uid:me.uid,hidden:true,updatedAt:serverTimestamp()},{merge:true});
  hiddenMessageKeys.add(currentMessageForAction.id);messageActions.style.display='none';
  showConversation(activeStudent,activeConversationId,'Realtime');
 }catch(e){showToast('Delete failed: '+e.message);}
};
actionDeleteEveryone.onclick=async()=>{
 if(!currentMessageForAction)return;
 try{
  const ref=doc(db,'conversations',activeConversationId,'messages',currentMessageForAction.id);
  if(activeConversationId===adminConversationId()){
   await updateDoc(ref,{deletedForStudent:true,deletedForStudentUid:me.uid,deletedAt:serverTimestamp()});
  }else{
   await updateDoc(ref,{deletedForEveryone:true,deletedByUid:me.uid,deletedAt:serverTimestamp()});
  }
  messageActions.style.display='none';
 }catch(e){showToast('Delete failed: '+e.message);}
};
function closeClearConfirm(){clearActions.style.display='none';if(window.pjmcClearHistoryActive){window.pjmcClearHistoryActive=false;suppressChatPop=true;try{history.back();}catch(_){suppressChatPop=false;}}}
clearCancel.onclick=closeClearConfirm;
clearConfirm.onclick=async()=>{
 try{
  await setDoc(doc(db,'chat_clears',activeConversationId+'__'+me.uid),
    {cid:activeConversationId,uid:me.uid,clearAt:serverTimestamp(),updatedAt:serverTimestamp()},{merge:true});
  clearActions.style.display='none';if(window.pjmcClearHistoryActive){window.pjmcClearHistoryActive=false;suppressChatPop=true;try{history.back();}catch(_){suppressChatPop=false;}}showToast('Chat cleared');showConversation(activeStudent,activeConversationId,'Realtime');
 }catch(e){showToast('Clear failed: '+e.message);}
};
replyCancel.onclick=()=>{replyTarget=null;replyBar.style.display='none';};
headerMenuBtn.onclick=()=>{if(activeConversationId)openChatSettings();};

privacyBtn.onclick=async()=>{await loadOwnPresence();updateNotifyToggle();privacyOverlay.style.display='flex';};
notifyBtn.onclick=()=>{showToast('Chat push notification server-side ON है। App में existing FCM token use होगा।');};
announcementBtn.onclick=openAnnouncements;
announcementClose.onclick=()=>announcementOverlay.style.display='none';
announcementOverlay.onclick=e=>{if(e.target===announcementOverlay)announcementOverlay.style.display='none';};
notifyToggle.onclick=()=>{showToast('Chat push notification app ke existing FCM system se automatic hai.');};
newMessageBar.onclick=()=>{messages.scrollTop=messages.scrollHeight;hideNewMessages();markConversationSeen(activeConversationId);};
privacyClose.onclick=()=>privacyOverlay.style.display='none';
privacyOverlay.onclick=e=>{if(e.target===privacyOverlay)privacyOverlay.style.display='none';};
lastSeenToggle.onclick=()=>saveShareLastSeen(!shareLastSeen);

search.oninput=renderList;
const chatFind=$('chatFind'),findInput=$('findInput'),findDate=$('findDate'),findType=$('findType');
let olderCursor=null,olderAvailable=false,findBusy=false,findGeneration=0,foundIds=[],foundAt=0;
const olderMessages=new Map();
function searchableMessages(){
 return chatFind.hidden ? currentMessages : [...new Map([...olderMessages,...currentMessages.map(m=>[m.id,m])]).values()]
   .sort((a,b)=>(a.createdAt?.toMillis?.()||0)-(b.createdAt?.toMillis?.()||0));
}
function matchesChatFind(m,term,day,kind){
 if(m.deletedForEveryone || (activeConversationId===adminConversationId() && m.deletedForStudent) || hiddenMessageKeys.has(m.id))return false;
 const stamp=m.createdAt?.toDate?.();
 if(currentClearAt && (!stamp || stamp.getTime()<=currentClearAt))return false;
 if(day && (!stamp || [stamp.getFullYear(),String(stamp.getMonth()+1).padStart(2,'0'),String(stamp.getDate()).padStart(2,'0')].join('-')!==day))return false;
 const content=(m.text||'')+' '+(m.fileName||'');
 if(kind==='link' && !/https?:\/\//i.test(content))return false;
 const raw=m.type||m.kind||(m.fileUrl?'document':'text'),type=raw==='gif'?'image':raw==='file'?'document':raw;
 if(kind && kind!=='link' && type!==kind)return false;
 return !term || content.normalize().toLocaleLowerCase().includes(term);
}
function selectFound(jump){
 const n=foundIds.length, selected=foundIds[foundAt];
 messages.querySelectorAll('.find-active').forEach(el=>el.classList.remove('find-active'));
 const el=selected && document.getElementById('legacy-msg-'+selected);
 const term=findInput.value.trim().toLocaleLowerCase();
 for(const mark of messages.querySelectorAll('mark.find-mark')){const parent=mark.parentNode;mark.replaceWith(document.createTextNode(mark.textContent));parent.normalize();}
 if(el && term){
   const textEl=el.querySelector('.msg-text');
   if(textEl){const walker=document.createTreeWalker(textEl,NodeFilter.SHOW_TEXT),nodes=[];while(walker.nextNode())nodes.push(walker.currentNode);
     for(const node of nodes){const txt=node.textContent,lower=txt.toLocaleLowerCase();
       if(lower.length!==txt.length || !lower.includes(term))continue;
       const f=document.createDocumentFragment();let start=0,end=0;
       while((end=lower.indexOf(term,start))>=0){f.append(txt.slice(start,end));const m=document.createElement('mark');m.className='find-mark';m.textContent=txt.slice(end,end+term.length);f.append(m);start=end+term.length;}
       f.append(txt.slice(start));node.replaceWith(f);
     }
   }
 }
 if(el){el.classList.add('find-active');if(jump)el.scrollIntoView({block:'center',behavior:'auto'});}
 const filtered=findInput.value.trim() || findDate.value || findType.value;
 $('findCount').textContent=filtered?(n?(foundAt+1)+' / '+n:'कोई नतीजा नहीं'):'शब्द, तारीख या फ़ाइल का प्रकार चुनें';
 $('findPrev').disabled=$('findNext').disabled=n<2;
 $('findOlder').hidden=!olderAvailable;$('findOlder').disabled=findBusy;
}
function refreshChatFind(jump=false,reset=false){
 if(chatFind.hidden)return;
 const old=reset?null:foundIds[foundAt],q=findInput.value.trim().normalize().toLocaleLowerCase();
 foundIds=q||findDate.value||findType.value ? searchableMessages().filter(m=>matchesChatFind(m,q,findDate.value,findType.value)).reverse().map(m=>m.id):[];
 foundAt=Math.max(0,foundIds.indexOf(old));selectFound(jump);
}
function closeFind(){
 if(chatFind.hidden)return;
 chatFind.hidden=true;$('chatSearchBtn').setAttribute('aria-expanded','false');
 findGeneration++;findBusy=false;olderMessages.clear();olderCursor=liveFindCursor;olderAvailable=liveHasOlder;
 $('findOlder').textContent='पुराने मैसेज खोजें';findInput.value=findDate.value=findType.value='';foundIds=[];foundAt=0;
 renderCurrentMessages(false);
}
let liveFindCursor=null,liveHasOlder=false;
$('chatSearchBtn').onclick=()=>{
 if(!activeConversationId)return;
 if(!chatFind.hidden){closeFind();return;}
 chatFind.hidden=false;$('chatSearchBtn').setAttribute('aria-expanded','true');findInput.focus();refreshChatFind();
};
function stepFound(step){if(foundIds.length){foundAt=(foundAt+step+foundIds.length)%foundIds.length;selectFound(true);}}
$('findClose').onclick=()=>{closeFind();$('chatSearchBtn').focus();};
$('findNext').onclick=()=>stepFound(1);$('findPrev').onclick=()=>stepFound(-1);
for(const el of [findInput,findDate,findType])el.addEventListener('input',()=>refreshChatFind(true,true));
findInput.addEventListener('keydown',e=>{if(e.key==='Enter'&&!e.isComposing){e.preventDefault();stepFound(e.shiftKey?-1:1);}});
chatFind.addEventListener('keydown',e=>{if(e.key==='Escape'){e.preventDefault();$('findClose').click();}});
$('findOlder').onclick=async()=>{
 if(findBusy || !olderCursor || !olderAvailable)return;
 const cid=activeConversationId,gen=findGeneration;
 findBusy=true;$('findOlder').disabled=true;$('findOlder').textContent='लोड हो रहा है…';
 try{
   const page=await getDocs(query(collection(db,'conversations',cid,'messages'),orderBy('createdAt','desc'),startAfter(olderCursor),limit(150)));
   if(gen!==findGeneration || cid!==activeConversationId)return;
   page.forEach(d=>{const m={...d.data(),id:d.id};if(!currentClearAt || m.createdAt?.toMillis?.()>currentClearAt)olderMessages.set(d.id,m);});
   const last=page.docs.at(-1);olderCursor=last;olderAvailable=page.size===150 && (!currentClearAt || last.data().createdAt?.toMillis?.()>currentClearAt);
   const h=messages.scrollHeight,top=messages.scrollTop;renderCurrentMessages(false);messages.scrollTop=top+messages.scrollHeight-h;refreshChatFind(true);
 }catch(e){if(gen===findGeneration)showToast('पुराने मैसेज लोड नहीं हुए। फिर कोशिश करें।');}
 finally{if(gen===findGeneration){findBusy=false;selectFound(false);$('findOlder').textContent='पुराने मैसेज खोजें';}}
};

input.oninput=()=>{
 emojiPicker.style.display='none';
 send.disabled=!(input.value.trim()||selectedFile);

 if(!activeConversationId||!me)return;

 publishOwnTyping();
};

input.onblur=()=>{
 /* Attachment/camera can cause blur, so use the idle timeout. */
 scheduleTypingClear(activeConversationId);
};

async function sendPush(targets,title,body,cid,type='message',extra={}){
 try{
  const payload={title:String(title||'PJMC Messages'),body:String(body||'New message'),cid:String(cid||''),type:String(type||'message'),...extra};
  if(Array.isArray(targets)) payload.targets=targets;
  const r=await fetch('firebase_msg_notify.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify(payload)});
  const raw=await r.text();
  let data;
  try{data=JSON.parse(raw)}catch{throw new Error('FCM notify response invalid: '+raw.substring(0,220));}
  if(!data.success){console.warn('Chat push failed:',data.message||'Unknown error',data);return data;}
  return data;
 }catch(e){console.warn('Chat push failed:',e);return {success:false,message:e.message||'Push failed'};}
}

const pendingTextChats=new Set();
function currentRecipient(){
 const cid=activeConversationId;
 if(!cid||!me)return null;
 const isAdmin=cid===adminConversationId();
 return {cid,isAdmin,uid:isAdmin?'admin':cid.split('__').find(u=>u!==me.uid),
         name:isAdmin?'शिवम सर':($('hname').textContent||'छात्र')};
}
async function publishDirect(target,ref,text,reply,media){
 const preview=media?({image:'📷 Photo',gif:'📷 Photo',video:'🎥 Video',audio:'🎙 Audio'}[media.kind]||'📎 '+media.name):text.substring(0,500);
 const data={text,type:media?.kind||'text',senderUid:me.uid,senderName:PJMC.myName,senderRole:'student',
             recipientUid:target.uid,createdAt:serverTimestamp(),delivered:false,seen:false};
 if(media)Object.assign(data,{fileUrl:media.url,filePath:media.path||'',fileName:media.name||'Attachment',fileSize:media.size||0,mime:media.mime||''});
 if(reply)Object.assign(data,{replyToId:reply.id,replyToText:(reply.text||reply.fileName||'').substring(0,500),replyToSender:reply.senderName||''});
 const batch=writeBatch(db);
 batch.set(ref,data);
 batch.set(doc(db,'conversations',target.cid),{conversationId:target.cid,updatedAt:serverTimestamp(),lastMessage:preview,lastSenderUid:me.uid,lastSenderName:PJMC.myName},{merge:true});
 await batch.commit();
 sendPush([target.isAdmin?'__ADMIN__':target.uid],target.isAdmin?'PJMC Student':'PJMC Student Chat',preview,target.cid,'message',{messageId:ref.id}).catch(e=>console.warn('Push',e));
}
function queueAttachment(target,file,caption,reply){
 if(!target||!file||target.cid!==activeConversationId){showToast('मूल चैट खोलकर फिर भेजें।');return false;}
 if(file.size>30*1024*1024){showToast('फ़ाइल 30 MB के अंदर रखें।');return false;}
 const ref=doc(collection(db,'conversations',target.cid,'messages'));
 const accepted=PJMCChatMedia.startTransfer({cid:target.cid,name:target.name,file,
   publish:media=>publishDirect(target,ref,caption,reply,media)});
 if(!accepted){showToast('इस चैट में पिछला अपलोड पूरा करें या रद्द करें।');return false;}
 if(replyTarget===reply){replyTarget=null;replyBar.style.display='none';}
 return true;
}
async function sendMessage(){
 const target=currentRecipient(),text=input.value.trim(),file=selectedFile,reply=replyTarget;
 if(!target||(!text&&!file))return;
 if(file){
   if(queueAttachment(target,file,text,reply)){clearSelectedFile();input.value='';send.disabled=true;clearOwnTyping(target.cid);}
   return;
 }
 if(pendingTextChats.has(target.cid))return;
 pendingTextChats.add(target.cid);send.disabled=true;
 const ref=doc(collection(db,'conversations',target.cid,'messages'));
 try{
   await publishDirect(target,ref,text,reply,null);
   if(activeConversationId===target.cid){
     if(input.value.trim()===text){input.value='';clearOwnTyping(target.cid);}
     if(replyTarget===reply){replyTarget=null;replyBar.style.display='none';}
   }
 }catch(e){showToast('मैसेज नहीं गया: '+e.message);}
 finally{pendingTextChats.delete(target.cid);if(activeConversationId===target.cid)send.disabled=!(input.value.trim()||selectedFile);}
}

send.onclick=sendMessage;
input.onkeydown=e=>{if(e.key==="Enter"&&!e.shiftKey){e.preventDefault();sendMessage()}};

(async()=>{
 ensureMessageListHistory();
 updateNotifyToggle();
 // Render the PHP-loaded student list immediately.
 // This keeps the list visible even if a Firebase status listener/rule has an error.
 renderList();
 try{
  await firebaseLogin();
  try{const toolsContext={db,me,role:"student",students:window.PJMC.students,sendPush};window.__PJMC_TOOLS_CONTEXT=toolsContext;if(typeof window.__PJMC_TOOLS_INIT==="function")window.__PJMC_TOOLS_INIT(toolsContext);else window.dispatchEvent(new CustomEvent("pjmc-tools-context",{detail:toolsContext}));}catch(e){console.warn("PJMC Chat module disabled; core chat remains available:",e);}
  bindTypingLifecycle();
  startActivityListeners();
  window.addEventListener("pagehide",stopActivityListeners);
  window.addEventListener("pageshow",event=>{if(event.persisted && me?.uid===PJMC.myUid)startActivityListeners();});
  loadSeenStatusIds();
  await loadOwnPresence();
  startOwnPresence();
  startAnnouncementListener();
  startStatusListeners();
  renderList();
  const linkedCid=new URLSearchParams(location.search).get('cid');
  if(linkedCid===adminConversationId())openAdmin();
  else if(linkedCid){const peer=PJMC.students.find(s=>uidFor(s.id)!==me.uid && pairId(me.uid,uidFor(s.id))===linkedCid);if(peer)openStudent(peer);}
 }catch(e){
  // Do not replace the student list when Firebase has a secondary error.
  // Show the Firebase error as a small toast instead.
  showToast('Firebase connection failed: '+e.message);
 }
})();
</script>

<script type="module">
/* Existing secondary chat tools, available from chat settings. */
import {
  collection, doc, getDoc, getDocs, getCountFromServer, setDoc, addDoc, updateDoc, deleteDoc, arrayUnion,
  query, where, orderBy, limit, onSnapshot, serverTimestamp, Timestamp, writeBatch
} from 'https://www.gstatic.com/firebasejs/12.19.0/firebase-firestore.js';

const esc = (v='') => String(v ?? '').replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;').replaceAll("'",'&#39;');
const when = ts => { try { const d = ts?.toDate ? ts.toDate() : (ts instanceof Date ? ts : new Date(ts)); return Number.isNaN(d.getTime()) ? '' : d.toLocaleString('en-IN',{day:'2-digit',month:'short',hour:'2-digit',minute:'2-digit'}); } catch { return ''; } };
const millis = v => { try { return v?.toMillis ? v.toMillis() : (v instanceof Date ? v.getTime() : Number(v || 0)); } catch { return 0; } };
const classNum = value => { const m = String(value ?? '').match(/(?:class\s*)?(6|7|8|9|10)(?:\D|$)/i); return m ? Number(m[1]) : null; };
const idSafe = value => String(value ?? '').replace(/[^A-Za-z0-9_-]/g,'').slice(0,100);
const URL_RE = /https?:\/\/[^\s<>"']+/gi;

async function initPjmcTools(ctx) {
  const {db, me, role, students: rawStudents = [], sendPush = async () => ({success:false})} = ctx || {};
  if (!db || !me || !me.uid) return;
  const isAdmin = role === 'admin';
  const students = Array.isArray(rawStudents) ? rawStudents : [];
  const uid = me.uid;
  const displayName = isAdmin ? 'PJMC Admin' : (window.PJMC?.myName || 'Student');
  const cacheKey = `pjmc_tools_${uid}`;
  const state = {tab:'starred', groups:[], activeGroup:null, messages:[], stopMessages:null, stopGroups:null, stopTab:null, busy:false, draftFile:null, search:'', customForm:false, historyPushed:false, lockOpen:false, dndStart:'21:00', dndEnd:'07:00'};

  const style = document.createElement('style');
  style.id = 'pjmc-tools-style';
  style.textContent = `
  .pjp-overlay{position:fixed;inset:0;z-index:99999;display:none;background:#f5f7fb;padding:0;align-items:stretch;justify-content:stretch;font:15px/1.45 Arial,Helvetica,sans-serif;color:#17243b}
  .pjp-overlay.open{display:flex}.pjp-shell{height:100dvh;width:100%;min-height:0;background:#f5f7fb;border-radius:0;display:flex;flex-direction:column;overflow:hidden;box-shadow:none}
  .pjp-head{display:flex;align-items:center;gap:10px;padding:12px 14px;background:#075e54;color:#fff;flex:none}.pjp-brand{font-size:16px;font-weight:800;letter-spacing:.2px}.pjp-small{font-size:11px;color:#d1deef}.pjp-head-right{margin-left:auto;display:flex;gap:7px}.pjp-head button{border:0;border-radius:9px;padding:8px 11px;min-height:40px;background:#294465;color:#fff;cursor:pointer}
  .pjp-tabs{display:flex;gap:6px;padding:8px;background:#e8edf5;overflow:auto;flex:none}.pjp-tab{flex:0 0 auto;border:0;border-radius:18px;padding:9px 13px;min-height:40px;background:#fff;color:#29415e;font-weight:700;cursor:pointer}.pjp-tab.active{background:#075e54;color:#fff}
  .pjp-body{min-height:0;flex:1;overflow:auto;padding:14px}.pjp-toolbar{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:12px}.pjp-input,.pjp-select,.pjp-textarea{width:100%;min-width:0;border:1px solid #d2dae6;background:#fff;border-radius:10px;padding:11px 12px;font:inherit;color:#17243b;outline:none}.pjp-input:focus,.pjp-select:focus,.pjp-textarea:focus{border-color:#375f95;box-shadow:0 0 0 3px #375f951a}.pjp-textarea{resize:vertical;min-height:76px}.pjp-btn{border:0;border-radius:10px;background:#174a79;color:#fff;padding:10px 13px;min-height:42px;font-weight:700;cursor:pointer}.pjp-btn.alt{background:#e2e8f1;color:#233a59}.pjp-btn.gold{background:#d9b66f;color:#1d2b42}.pjp-btn.danger{background:#a62838}.pjp-btn:disabled{opacity:.45;cursor:not-allowed}
  .pjp-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,280px),1fr));gap:11px}.pjp-card{background:#fff;border:1px solid #e0e6ef;border-radius:14px;padding:13px;box-shadow:0 2px 8px #122c4910}.pjp-card h3{margin:0 0 7px;font-size:15px;color:#142b48}.pjp-muted{color:#64748b;font-size:12px}.pjp-row{display:flex;gap:9px;align-items:center}.pjp-row>*{min-width:0}.pjp-grow{flex:1;min-width:0}.pjp-chip{display:inline-block;border-radius:20px;background:#edf2f8;color:#294766;padding:4px 8px;font-size:11px;font-weight:700;margin:2px}.pjp-empty{padding:28px 12px;text-align:center;color:#68788e;background:#fff;border-radius:12px;border:1px dashed #c9d4e4}.pjp-error{background:#fff0f0;color:#8d1e2b;padding:10px;border-radius:9px;margin:8px 0}.pjp-success{background:#eaf8ef;color:#17623a;padding:10px;border-radius:9px;margin:8px 0}
  .pjp-chat{display:flex;flex-direction:column;height:100%;min-height:360px;background:#eaf0f3;border-radius:13px;overflow:hidden}.pjp-chat-head{padding:10px 12px;display:flex;gap:8px;align-items:center;background:#fff;border-bottom:1px solid #dce3ea}.pjp-pinbar{padding:7px 10px;background:#fff5d9;border-bottom:1px solid #f0dfaf;font-size:12px;cursor:pointer}.pjp-msgs{flex:1;min-height:140px;overflow:auto;padding:12px;display:flex;flex-direction:column;gap:7px;background-image:radial-gradient(#64748b12 .7px,transparent .7px);background-size:12px 12px}.pjp-msg{max-width:min(84%,620px);align-self:flex-start;background:#fff;border-radius:10px 10px 10px 3px;padding:9px 10px;box-shadow:0 1px 2px #122c4910;overflow-wrap:anywhere}.pjp-msg.mine{align-self:flex-end;background:#dcefd8;border-radius:10px 10px 3px 10px}.pjp-msg.deleted{font-style:italic;color:#6b7280}.pjp-msg-meta{display:flex;justify-content:flex-end;gap:6px;color:#6b7280;font-size:11px;margin-top:4px}.pjp-msg-actions{display:flex;gap:5px;flex-wrap:wrap;margin-top:6px}.pjp-mini{font-size:11px;padding:5px 7px;min-height:30px;border-radius:8px;background:#eef2f7;color:#29415e;border:0;cursor:pointer}.pjp-composer{display:flex;gap:7px;padding:9px;background:#fff;border-top:1px solid #dce3ea;align-items:flex-end}.pjp-composer textarea{min-height:42px;max-height:120px;flex:1;resize:vertical}.pjp-linkpreview{font-size:11px;color:#3b5d81;border-left:3px solid #d9b66f;padding:4px 7px;margin-top:5px;background:#f4f7fb}.pjp-mention{background:#fff1b8;border-radius:3px;padding:0 2px}.pjp-bar{height:7px;background:#e8edf4;border-radius:10px;overflow:hidden}.pjp-bar span{display:block;height:100%;background:#2f8060}.pjp-option{display:flex;gap:9px;align-items:center;margin:8px 0;padding:9px;border:1px solid #e0e6ef;border-radius:9px;background:#fbfcfe}.pjp-stat{font-size:26px;font-weight:800;color:#102744}.pjp-footnote{margin-top:8px;font-size:11px;color:#718096}
  .pjp-overlay.pjp-dark .pjp-shell{background:#0b141a;color:#e9edef}.pjp-overlay.pjp-dark .pjp-head{background:#07151f}.pjp-overlay.pjp-dark .pjp-tabs{background:#101d24}.pjp-overlay.pjp-dark .pjp-tab{background:#202c33;color:#e9edef}.pjp-overlay.pjp-dark .pjp-tab.active{background:#d9b66f;color:#17243b}.pjp-overlay.pjp-dark .pjp-card,.pjp-overlay.pjp-dark .pjp-empty,.pjp-overlay.pjp-dark .pjp-chat-head,.pjp-overlay.pjp-dark .pjp-composer{background:#111b21;border-color:#2a3942;color:#e9edef}.pjp-overlay.pjp-dark .pjp-muted,.pjp-overlay.pjp-dark .pjp-footnote{color:#aebac1}.pjp-overlay.pjp-dark .pjp-input,.pjp-overlay.pjp-dark .pjp-select,.pjp-overlay.pjp-dark .pjp-textarea{background:#202c33;color:#e9edef;border-color:#394b55}.pjp-overlay.pjp-dark .pjp-msg:not(.mine){background:#202c33;color:#e9edef}.pjp-overlay.pjp-dark .pjp-msg.mine{background:#005c4b;color:#e9edef}.pjp-overlay.pjp-dark .pjp-option,.pjp-overlay.pjp-dark .pjp-notice{background:#17252d;border-color:#34454e;color:#e9edef}.pjp-overlay.pjp-dark .pjp-mini,.pjp-overlay.pjp-dark .pjp-btn.alt{background:#263841;color:#e9edef}.pjp-overlay.pjp-dark .pjp-pinbar{background:#3c3420;color:#ffe3a3;border-color:#64552b}
  .pjp-checkrow{display:flex;gap:8px;align-items:center;margin:5px 0}.pjp-checkrow input{width:18px;height:18px}.pjp-notice{font-size:12px;color:#52657e;background:#edf3fa;border-radius:9px;padding:9px;margin-bottom:10px}
  @media(max-width:640px){.pjp-overlay{padding:0}.pjp-shell{height:100dvh;width:100%;border-radius:0;min-height:0}.pjp-head{padding-top:calc(10px + env(safe-area-inset-top,0px))}.pjp-body{padding:10px}.pjp-msg{max-width:92%}.pjp-tab{padding:8px 11px}.pjp-grid{grid-template-columns:1fr}}
  `;
  document.head.appendChild(style);

  const trigger=document.getElementById('otherChatTools');trigger.hidden=false;
  const overlay = document.createElement('div'); overlay.className='pjp-overlay'; overlay.id='pjmcToolsOverlay'; overlay.setAttribute('role','dialog'); overlay.setAttribute('aria-modal','true');
  overlay.innerHTML = `<section class="pjp-shell"><header class="pjp-head"><div><div class="pjp-brand">PJMC Chat</div><div class="pjp-small">Polls · Homework · Events</div></div><div class="pjp-head-right"><button type="button" id="pjpThemeBtn" aria-label="Theme बदलें" title="Theme बदलें">🌗 Auto</button><button type="button" id="pjpLockBtn" aria-label="Chat lock">🔒</button><button type="button" id="pjpClose" aria-label="बंद करें">✕</button></div></header><nav class="pjp-tabs" id="pjpTabs" aria-label="Chat tools tabs"></nav><main class="pjp-body" id="pjpBody"></main></section>`;
  document.body.appendChild(overlay);
  const body = overlay.querySelector('#pjpBody'), tabs = overlay.querySelector('#pjpTabs'), closeBtn = overlay.querySelector('#pjpClose'), lockBtn = overlay.querySelector('#pjpLockBtn'), themeBtn = overlay.querySelector('#pjpThemeBtn');
  const tabNames = [['polls','Polls'],['starred','Starred'],['events','Events'],['homework','Homework'],['doubts','Doubt Box'],['safety','Safety'],['settings','Settings']];
  if (isAdmin) tabNames.push(['admin','Admin']);

  const say = msg => { let n=overlay.querySelector('.pjp-toast'); if(!n){n=document.createElement('div');n.className='pjp-toast';n.style.cssText='position:absolute;left:50%;bottom:18px;transform:translateX(-50%);z-index:20;background:#102744;color:white;padding:10px 14px;border-radius:20px;max-width:90%;box-shadow:0 6px 25px #00112855';overlay.querySelector('.pjp-shell').appendChild(n);} n.textContent=String(msg);n.style.display='block';clearTimeout(n._t);n._t=setTimeout(()=>n.style.display='none',2800); };
  const setBusy = yes => { state.busy=!!yes; body.querySelectorAll('button[data-busy]').forEach(b=>b.disabled=state.busy); };
  const memberName = memberUid => { const s=students.find(x=>`student_${x.id}`===memberUid); return s?.student_name || (memberUid===uid ? displayName : memberUid==='pjmc_admin'?'PJMC Admin':memberUid); };
  const classLabel = s => { const n=classNum(s?.class); return n ? `Class ${n}` : String(s?.class||''); };
  const safeTimestamp = ts => millis(ts) ? when(ts) : 'अभी';
  const readLocal = () => { try{return JSON.parse(localStorage.getItem(cacheKey)||'{}')||{};}catch{return {};} };
  const writeLocal = value => { try{localStorage.setItem(cacheKey,JSON.stringify({...readLocal(),...value}));}catch{} };
  function applyToolsTheme(){const mode=readLocal().themeMode||'auto';const dark=mode==='dark'||(mode==='auto'&&!!window.matchMedia?.('(prefers-color-scheme: dark)').matches);overlay.classList.toggle('pjp-dark',dark);themeBtn.textContent=mode==='auto'?'🌗 Auto':mode==='dark'?'☀️ Light':'🌙 Dark';themeBtn.title='Theme mode: '+mode;}
  const dndActive = () => { const s=readLocal();const start=s.dndStart||state.dndStart,end=s.dndEnd||state.dndEnd;const now=new Date();const mins=now.getHours()*60+now.getMinutes();const parse=v=>{const p=String(v||'').split(':').map(Number);return (p[0]||0)*60+(p[1]||0);};const a=parse(start),b=parse(end);return a===b?false:(a<b?mins>=a&&mins<b:mins>=a||mins<b); };
  let stopGroupMessages=null;
  function closeHistorySafe(){ if(state.historyPushed){state.historyPushed=false;history.back();}else hidePanel(); }
  function hidePanel(fromPop=false){ overlay.classList.remove('open');document.body.style.overflow='';stopGroupMessages?.();stopGroupMessages=null; if(state.stopGroups){state.stopGroups();state.stopGroups=null;} if(state.stopTab){state.stopTab();state.stopTab=null;} state.activeGroup=null;state.messages=[]; if(!fromPop)state.historyPushed=false; }
  function openPanel(){ if(overlay.classList.contains('open'))return; state.locked=!!readLocal().pinHash;state.lockOpen=!state.locked;overlay.classList.add('open');document.body.style.overflow='hidden'; history.pushState({pjmcOtherTools:true,token:Date.now()},'',location.href);state.historyPushed=true;renderTabs();loadTab(state.tab); }
  trigger.addEventListener('click',openPanel);
  closeBtn.addEventListener('click',closeHistorySafe);
  overlay.addEventListener('click',e=>{if(e.target===overlay)closeHistorySafe();});
  window.addEventListener('popstate',e=>{if(overlay.classList.contains('open')){e.stopImmediatePropagation();hidePanel(true);}},true);
  window.addEventListener('online',()=>flushOfflineQueue().catch(()=>{}));

  function renderTabs(){ tabs.innerHTML=''; tabNames.forEach(([key,label])=>{const b=document.createElement('button');b.type='button';b.className='pjp-tab'+(state.tab===key?' active':'');b.textContent=label;b.dataset.tab=key;tabs.appendChild(b);}); }
  tabs.addEventListener('click',e=>{const b=e.target.closest('[data-tab]');if(!b)return;stopGroupMessages?.();stopGroupMessages=null;state.activeGroup=null;state.tab=b.dataset.tab;renderTabs();loadTab(state.tab);});
  async function loadTab(tab){ if(state.locked && !state.lockOpen){renderLock();return;} body.innerHTML='<div class="pjp-empty">Loading…</div>';try{if(tab==='polls')await renderPolls();else if(tab==='starred')await renderStarred();else if(tab==='events')await renderEvents();else if(tab==='homework')await renderHomework();else if(tab==='doubts')await renderDoubts();else if(tab==='safety')await renderSafety();else if(tab==='settings')await renderSettings();else if(tab==='admin')await renderAdmin();}catch(e){body.innerHTML=`<div class="pjp-error">डेटा लोड नहीं हुआ: ${esc(e?.message||e)}<br><span class="pjp-muted">Firestore rules और network जाँचें।</span></div><button class="pjp-btn alt" id="pjpRetry">फिर कोशिश करें</button>`;body.querySelector('#pjpRetry')?.addEventListener('click',()=>loadTab(tab));} }
  function setContent(html){body.innerHTML=html;}
  function empty(message){return `<div class="pjp-empty">${esc(message)}</div>`;}
  function groupMemberUids(g){return Array.isArray(g?.memberUids)?g.memberUids:[];}
  function studentFor(uid){return students.find(s=>`student_${s.id}`===uid)||null;}
  function canViewGroup(g){return isAdmin||groupMemberUids(g).includes(uid);}
  function canSendGroup(g){return isAdmin||g.sendMode!=='teachers_only';}
  async function fetchGroups(){
    let q;
    if(isAdmin) q=query(collection(db,'pjmc_groups'),limit(100));
    else q=query(collection(db,'pjmc_groups'),where('memberUids','array-contains',uid),limit(60));
    const snap=await getDocs(q);state.groups=snap.docs.map(d=>({id:d.id,...d.data()})).filter(canViewGroup);return state.groups;
  }
  async function ensureGroupAdmin(){if(!isAdmin)throw new Error('यह काम केवल Admin/Teacher कर सकते हैं।');}
  function renderGroupCard(g){const count=groupMemberUids(g).length;const preview=g.lastMessage||'अभी कोई message नहीं';const pinned=!!readLocal().pinnedGroups?.includes(g.id);const muted=!!readLocal().mutedGroups?.includes(g.id);const archived=!!readLocal().archivedGroups?.includes(g.id);return `<article class="pjp-card" data-group-card="${esc(g.id)}"><div class="pjp-row"><div class="pjp-grow"><h3>${esc(g.groupName||'PJMC Group')}</h3><div class="pjp-muted">${esc(g.className||'Custom group')} · ${count} members · ${g.sendMode==='teachers_only'?'Only teachers can send':'Everyone can send'}</div></div>${pinned?'<span title="Pinned">📌</span>':''}</div><p style="margin:8px 0">${esc(preview).slice(0,160)}</p><div class="pjp-row"><button class="pjp-btn" data-open-group="${esc(g.id)}">Open chat</button><button class="pjp-btn alt" data-pin-group="${esc(g.id)}">${pinned?'Unpin':'Pin'}</button><button class="pjp-btn alt" data-mute-group="${esc(g.id)}">${muted?'Unmute':'Mute'}</button>${isAdmin?`<button class="pjp-btn alt" data-info-group="${esc(g.id)}">Manage</button>`:''}${archived?'<span class="pjp-chip">Archived</span>':''}</div></article>`;}
  async function renderGroups(){
    const groups=await fetchGroups(); const local=readLocal();
    const showArchived=!!local.showArchivedGroups; const visible=groups.filter(g=>showArchived||!(local.archivedGroups||[]).includes(g.id)).sort((a,b)=>Number((local.pinnedGroups||[]).includes(b.id))-Number((local.pinnedGroups||[]).includes(a.id))||millis(b.updatedAt)-millis(a.updatedAt));
    setContent(`<div class="pjp-toolbar"><input class="pjp-input" id="pjpGroupSearch" placeholder="Group खोजें…" style="flex:1;min-width:150px"><button class="pjp-btn alt" id="pjpArchived">${showArchived?'Active groups':'Archived groups'}</button>${isAdmin?'<button class="pjp-btn gold" id="pjpAutoGroups">Class 6–10 Groups बनाएं</button><button class="pjp-btn" id="pjpNewGroup">+ New Group</button>':''}</div><div id="pjpGroupForm"></div><div class="pjp-grid" id="pjpGroupList">${visible.length?visible.map(renderGroupCard).join(''):empty('अभी कोई group नहीं है।')}</div><p class="pjp-footnote">Class groups Firestore की नई <code>pjmc_groups</code> collection में सुरक्षित होते हैं। पुराने conversations नहीं बदले जाते।</p>`);
    body.querySelector('#pjpGroupSearch').addEventListener('input',e=>{const term=e.target.value.trim().toLowerCase();body.querySelectorAll('[data-group-card]').forEach(card=>{card.style.display=card.textContent.toLowerCase().includes(term)?'':'none';});});
    body.querySelector('#pjpArchived').onclick=()=>{writeLocal({showArchivedGroups:!showArchived});renderGroups().catch(err=>say(err.message));};
    body.querySelector('#pjpAutoGroups')?.addEventListener('click',createClassGroups);
    body.querySelector('#pjpNewGroup')?.addEventListener('click',showNewGroupForm);
    body.querySelector('#pjpGroupList').addEventListener('click',e=>{const b=e.target.closest('button');if(!b)return;const g=groups.find(x=>x.id===b.dataset.openGroup||x.id===b.dataset.pinGroup||x.id===b.dataset.muteGroup||x.id===b.dataset.infoGroup);if(!g)return;if(b.dataset.openGroup)openGroup(g);else if(b.dataset.pinGroup)toggleGroupLocal('pinnedGroups',g.id);else if(b.dataset.muteGroup)toggleGroupLocal('mutedGroups',g.id);else if(b.dataset.infoGroup)manageGroup(g);});
  }
  async function createClassGroups(){
    await ensureGroupAdmin(); const list=[6,7,8,9,10]; const batch=writeBatch(db); let made=0;
    for(const n of list){const matches=students.filter(s=>classNum(s.class)===n);if(!matches.length)continue;const ref=doc(db,'pjmc_groups',`class_${n}`);const old=await getDoc(ref);const members=[...new Set(matches.map(s=>`student_${s.id}`))];batch.set(ref,{groupName:`Class ${n} Group`,className:`Class ${n}`,isClassGroup:true,memberUids:members,memberNames:matches.map(s=>s.student_name||'Student'),sendMode:old.exists()?(old.data().sendMode||'teachers_only'):'teachers_only',createdByUid:old.exists()?(old.data().createdByUid||uid):uid,createdAt:old.exists()?(old.data().createdAt||serverTimestamp()):serverTimestamp(),updatedAt:serverTimestamp(),pinnedMessageIds:old.exists()?(old.data().pinnedMessageIds||[]):[]}, {merge:true});made++;}
    if(!made){say('students table से Class 6–10 के matching विद्यार्थी नहीं मिले। class field जाँचें।');return;}await batch.commit();say(`${made} class groups create/update हुए।`);await renderGroups();
  }
  function showNewGroupForm(){
    const form=body.querySelector('#pjpGroupForm');const classOptions=[...new Set(students.map(classLabel).filter(Boolean))].sort().map(c=>`<option>${esc(c)}</option>`).join('');
    form.innerHTML=`<div class="pjp-card" style="margin-bottom:12px"><h3>New custom group</h3><div class="pjp-grid"><label>Group name<input class="pjp-input" id="pjpNewName" maxlength="80" placeholder="जैसे Maths Doubt Group"></label><label>Class filter<select class="pjp-select" id="pjpNewClass"><option value="">All classes</option>${classOptions}</select></label><label>Group mode<select class="pjp-select" id="pjpNewMode"><option value="teachers_only">Only teachers can send</option><option value="everyone">Everyone can send</option></select></label></div><input class="pjp-input" id="pjpMemberSearch" placeholder="Student नाम से खोजें" style="margin-top:9px"><div id="pjpMemberList" style="max-height:180px;overflow:auto;margin:8px 0"></div><div class="pjp-row"><button class="pjp-btn" id="pjpCreateGroup">Create group</button><button class="pjp-btn alt" id="pjpCancelGroup">Cancel</button></div></div>`;
    const renderMembers=()=>{const term=form.querySelector('#pjpMemberSearch').value.toLowerCase(),cl=form.querySelector('#pjpNewClass').value;const matches=students.filter(s=>(!cl||classLabel(s)===cl)&&(`${s.student_name||''} ${s.class||''} ${s.admission_no||''}`).toLowerCase().includes(term)).slice(0,250);form.querySelector('#pjpMemberList').innerHTML=matches.map(s=>`<label class="pjp-checkrow"><input type="checkbox" value="student_${esc(s.id)}" data-member><span>${esc(s.student_name||'Student')} <small class="pjp-muted">${esc(classLabel(s))}</small></span></label>`).join('')||empty('कोई विद्यार्थी नहीं मिला।');};
    form.querySelector('#pjpMemberSearch').oninput=renderMembers;form.querySelector('#pjpNewClass').onchange=renderMembers;renderMembers();
    form.querySelector('#pjpCancelGroup').onclick=()=>form.innerHTML='';
    form.querySelector('#pjpCreateGroup').onclick=async()=>{try{await ensureGroupAdmin();const name=form.querySelector('#pjpNewName').value.trim();if(!name)throw new Error('Group name लिखें।');const members=[...new Set([...form.querySelectorAll('[data-member]:checked')].map(x=>x.value))];if(!members.length)throw new Error('कम से कम एक student चुनें।');const ref=await addDoc(collection(db,'pjmc_groups'),{groupName:name,className:form.querySelector('#pjpNewClass').value||'Custom',isClassGroup:false,memberUids:members,memberNames:members.map(memberName),sendMode:form.querySelector('#pjpNewMode').value,createdByUid:uid,createdAt:serverTimestamp(),updatedAt:serverTimestamp(),pinnedMessageIds:[]});say('Group बन गया।');await renderGroups();const g=await getDoc(ref);openGroup({id:ref.id,...g.data()});}catch(e){say(e.message||'Group create नहीं हुआ।');}};
  }
  function toggleGroupLocal(key,id){const s=readLocal(),arr=new Set(s[key]||[]);arr.has(id)?arr.delete(id):arr.add(id);writeLocal({[key]:[...arr]});renderGroups().catch(e=>say(e.message));}
  async function manageGroup(g){
    const members=groupMemberUids(g);const mode=prompt('Group mode लिखें: teachers_only या everyone',g.sendMode||'teachers_only');if(mode===null)return;if(!isAdmin)return;
    let nextMode=mode.trim()==='everyone'?'everyone':'teachers_only';const title=prompt('Group का नाम',g.groupName||'');if(title===null)return;
    try{await updateDoc(doc(db,'pjmc_groups',g.id),{groupName:title.trim().slice(0,80)||g.groupName,sendMode:nextMode,updatedAt:serverTimestamp()});say('Group details save हो गईं।');await renderGroups();}catch(e){say(e.message);}
  }
  async function openGroup(g){
    if(!canViewGroup(g)){say('आप इस group के member नहीं हैं।');return;}stopGroupMessages?.();state.draftFile=null;state.viewOnce=false;state.activeGroup=g;state.tab='groups';renderTabs();
    setContent(`<div class="pjp-chat"><div class="pjp-chat-head"><button class="pjp-btn alt" id="pjpGroupBack">←</button><div class="pjp-grow"><strong>${esc(g.groupName||'Group')}</strong><div class="pjp-muted">${groupMemberUids(g).length} members · ${g.sendMode==='teachers_only'?'Only teachers can send':'Everyone can send'}</div></div>${isAdmin?'<button class="pjp-btn alt" id="pjpGroupMembers">Members</button>':''}<button class="pjp-btn alt" id="pjpGroupPins">📌 Pins</button></div><div class="pjp-row" style="padding:7px;background:#fff"><input class="pjp-input" id="pjpCurrentSearch" placeholder="इस chat में खोजें…" style="padding:8px"></div><div id="pjpPinBar"></div><div class="pjp-msgs" id="pjpMessages" aria-live="polite">Loading messages…</div>${canSendGroup(g)?`<div class="pjp-composer"><button type="button" class="pjp-btn alt" id="pjpAttachGroup" aria-label="Attachment">＋</button><button type="button" class="pjp-btn alt" id="pjpViewOnce" aria-label="View once">1×</button><button type="button" class="pjp-btn alt" id="pjpQuickReply" aria-label="Quick replies">💬</button><textarea class="pjp-textarea" id="pjpGroupInput" maxlength="4000" rows="1" placeholder="Message लिखें… @name mention"></textarea><button class="pjp-btn" id="pjpSendGroup">➤</button><input type="file" id="pjpGroupFile" accept="image/*,video/*,audio/*,.pdf,.txt,.zip,.doc,.docx,.xls,.xlsx,.ppt,.pptx" style="display:none"></div><div id="pjpGroupFilePreview" class="pjp-muted" style="padding:0 10px 6px;background:#fff"></div>`:`<div class="pjp-composer"><div class="pjp-muted">इस group में केवल teachers/admin message भेज सकते हैं।</div></div>`}</div>`);
    body.querySelector('#pjpGroupBack').onclick=()=>{stopGroupMessages?.();stopGroupMessages=null;state.activeGroup=null;renderGroups().catch(e=>say(e.message));};
    body.querySelector('#pjpGroupPins').onclick=()=>showPinned(g);body.querySelector('#pjpCurrentSearch').addEventListener('input',e=>{const term=e.target.value.trim().toLowerCase();body.querySelectorAll('[data-msg]').forEach(el=>{el.style.display=!term||el.textContent.toLowerCase().includes(term)?'':'none';});});
    body.querySelector('#pjpGroupMembers')?.addEventListener('click',()=>manageMembers(g));
    const input=body.querySelector('#pjpGroupInput'), send=body.querySelector('#pjpSendGroup'), fileInput=body.querySelector('#pjpGroupFile'), filePreview=body.querySelector('#pjpGroupFilePreview'), viewOnceBtn=body.querySelector('#pjpViewOnce');
    body.querySelector('#pjpAttachGroup')?.addEventListener('click',()=>fileInput?.click());
    fileInput?.addEventListener('change',()=>{state.draftFile=fileInput.files?.[0]||null;send.textContent=state.draftFile?(g.groupName||'ग्रुप')+' को भेजें ➤':'➤';if(filePreview)filePreview.textContent=state.draftFile?'📎 '+state.draftFile.name+' · '+Math.ceil(state.draftFile.size/1024)+' KB':'';if(state.draftFile&&state.draftFile.size>30*1024*1024){say('File size 30 MB से कम रखें।');state.draftFile=null;send.textContent='➤';fileInput.value='';if(filePreview)filePreview.textContent='';}});
    viewOnceBtn?.addEventListener('click',()=>{state.viewOnce=!state.viewOnce;viewOnceBtn.classList.toggle('gold',state.viewOnce);viewOnceBtn.textContent=state.viewOnce?'1✓':'1×';say(state.viewOnce?'अगला media View Once होगा।':'View Once बंद है।');});
    body.querySelector('#pjpQuickReply')?.addEventListener('click',()=>{const replies=readLocal().quickReplies||['शाबाश! ऐसे ही मेहनत करते रहो।','समझ गया।','कृपया दोबारा समझाइए।'];const choice=prompt('Quick reply चुनें (1-'+replies.length+'):\n'+replies.map((r,i)=>`${i+1}. ${r}`).join('\n'),'1');if(choice===null)return;const n=Number(choice)-1;if(Number.isInteger(n)&&n>=0&&n<replies.length){input.value=(input.value?input.value+' ':'')+replies[n];input.focus();}else say('सही number चुनें।');});
    if(input){send.onclick=()=>sendGroupMessage(g,input);input.addEventListener('keydown',e=>{if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();sendGroupMessage(g,input);}});}
    const q=query(collection(db,'pjmc_groups',g.id,'messages'),orderBy('createdAt','asc'),limit(80));
    stopGroupMessages=onSnapshot(q,snap=>{const container=body.querySelector('#pjpMessages');if(!container)return;state.messages=snap.docs.map(d=>({id:d.id,...d.data()}));renderGroupMessages(g,container,state.messages);},err=>{const container=body.querySelector('#pjpMessages');if(container)container.innerHTML=`<div class="pjp-error">Messages load नहीं हुए: ${esc(err.message)}</div>`;});
    const pinBar=body.querySelector('#pjpPinBar');if((g.pinnedMessageIds||[]).length){pinBar.innerHTML=`<div class="pjp-pinbar" id="pjpPinJump">📌 ${g.pinnedMessageIds.length} pinned messages — खोलने के लिए टैप करें</div>`;pinBar.querySelector('#pjpPinJump').onclick=()=>showPinned(g);} else pinBar.innerHTML='';
  }
  function renderText(text,g){let safe=esc(text);safe=safe.replace(/(^|\s)(@[\p{L}\p{N}_-]{2,50})/gu,'$1<span class="pjp-mention">$2</span>');return safe.replace(URL_RE,(url)=>{const u=url.replace(/[),.!?]+$/,'');let domain='';try{domain=new URL(u).hostname;}catch{}return `<a href="${esc(u)}" target="_blank" rel="noopener noreferrer">${esc(u)}</a><div class="pjp-linkpreview">🔗 ${esc(domain||'Link preview')}</div>`;});}
  function renderGroupMessages(g,container,msgs){
    const before=container.scrollHeight-container.scrollTop-container.clientHeight<70;const local=readLocal();
    const restorePlayers=PJMCChatMedia.keepVideos(container);const markViewed=msgs.filter(m=>m.viewOnce&&m.senderUid!==uid&&!(Array.isArray(m.viewedByUids)&&m.viewedByUids.includes(uid)));const html=msgs.map(m=>{const deleted=!!m.deletedForEveryone,hidden=(local.hiddenMessages||[]).includes(`${g.id}__${m.id}`)||(local.blockedUids||[]).includes(m.senderUid),mine=m.senderUid===uid,expires=millis(m.expiresAt);const expired=expires>0&&expires<Date.now();const viewHidden=!!m.viewOnce&&(Array.isArray(m.viewedByUids)&&m.viewedByUids.includes(uid)&&!mine);if(hidden||viewHidden||expired)return '';let text=deleted?'यह message delete किया गया।':renderText(m.text||'',g);if(m.fileUrl&&!deleted){if(String(m.mime||'').startsWith('image/'))text+=`<div><button type="button" class="pj-photo-thumb" data-chat-photo aria-label="फोटो खोलें"><img src="${esc(m.fileUrl)}" alt="Attachment" style="max-width:220px;max-height:230px;border-radius:8px;margin-top:5px"></button></div>`;else if(String(m.mime||'').startsWith('video/')||m.type==='video')text+=PJMCChatMedia.videoHTML(m.fileUrl,m.fileSize,g.id+'/'+m.id);else text+=`<p><a href="${esc(m.fileUrl)}" target="_blank" rel="noopener">📎 ${esc(m.fileName||'Attachment')}</a></p>`;}const canEdit=mine&&!deleted&&Date.now()-millis(m.createdAt)<15*60*1000;return `<article class="pjp-msg ${mine?'mine':''} ${deleted?'deleted':''}" id="pjpm-${esc(m.id)}" data-msg="${esc(m.id)}"><div class="pjp-muted">${esc(m.senderName||memberName(m.senderUid))}${m.senderRole==='admin'?' · Admin':''}</div><div>${text}</div>${m.edited?'<div class="pjp-muted">edited</div>':''}<div class="pjp-msg-meta"><span>${esc(safeTimestamp(m.createdAt))}</span>${m.viewOnce?'<span>View once</span>':''}</div>${!deleted?`<div class="pjp-msg-actions"><button class="pjp-mini" data-star="${esc(m.id)}">☆ Star</button>${isAdmin?`<button class="pjp-mini" data-pin="${esc(m.id)}">📌 Pin</button>`:''}${canEdit?`<button class="pjp-mini" data-edit="${esc(m.id)}">Edit</button>`:''}${mine||isAdmin?`<button class="pjp-mini" data-delete="${esc(m.id)}">Delete for everyone</button>`:''}<button class="pjp-mini" data-hide="${esc(m.id)}">Hide for me</button><button class="pjp-mini" data-react="${esc(m.id)}" data-emoji="👍">👍</button><button class="pjp-mini" data-react="${esc(m.id)}" data-emoji="❤️">❤️</button><button class="pjp-mini" data-report="${esc(m.id)}">Report</button></div>`:''}</article>`;}).join('');container.innerHTML=html||empty('अभी कोई message नहीं है।');restorePlayers();if(before)container.scrollTop=container.scrollHeight;for(const m of markViewed.slice(0,30)){updateDoc(doc(db,'pjmc_groups',g.id,'messages',m.id),{viewedByUids:arrayUnion(uid)}).catch(()=>{});}
    container.onclick=async e=>{const b=e.target.closest('button');if(!b)return;const m=msgs.find(x=>x.id===b.dataset.star||x.id===b.dataset.pin||x.id===b.dataset.edit||x.id===b.dataset.delete||x.id===b.dataset.hide||x.id===b.dataset.react||x.id===b.dataset.report);if(!m)return;
      try{if(b.dataset.hide){const local=readLocal(),items=new Set(local.hiddenMessages||[]);items.add(`${g.id}__${m.id}`);writeLocal({hiddenMessages:[...items]});renderGroupMessages(g,container,state.messages);say('Message इस device से hide हुआ।');}else if(b.dataset.star)await toggleStar({scope:'group',groupId:g.id,messageId:m.id,text:m.text||'',senderName:m.senderName||'',createdAt:m.createdAt});else if(b.dataset.pin)await togglePin(g,m);else if(b.dataset.edit){const v=prompt('Message edit करें',m.text||'');if(v!==null&&v.trim())await updateDoc(doc(db,'pjmc_groups',g.id,'messages',m.id),{text:v.trim().slice(0,4000),edited:true,editedAt:serverTimestamp()});}else if(b.dataset.delete){if(confirm('इस group से message delete करें?'))await updateDoc(doc(db,'pjmc_groups',g.id,'messages',m.id),{deletedForEveryone:true,deletedByUid:uid,deletedAt:serverTimestamp()});}else if(b.dataset.react){await setDoc(doc(db,'pjmc_groups',g.id,'messages',m.id,'reactions',uid),{uid,emoji:b.dataset.emoji,updatedAt:serverTimestamp()},{merge:true});say('Reaction save हुई।');}else if(b.dataset.report)await reportMessage(g,m); }catch(err){say(err.message||'Action पूरा नहीं हुआ।');}
    };
    if(before)container.scrollTop=container.scrollHeight;
  }
  async function sendGroupMessage(g,input){
    if(input.dataset.sending==='yes')return;
    const file=state.draftFile,once=state.viewOnce,text=input.value.trim();if(!text&&!file)return;
    input.dataset.sending='yes';
    try{if(!canSendGroup(g)){say('Only teachers can send.');return;}if(!isAdmin){const controls=await getDoc(doc(db,'pjmc_settings','global'));if(controls.exists()&&controls.data().studentGroupChatEnabled===false){say('Admin ने student group messaging बंद किया है।');return;}}if(!navigator.onLine){if(file){say('Offline में attachment queue नहीं होती। Internet आने पर file चुनकर फिर भेजें।');return;}const q=readLocal(),arr=q.offlineQueue||[];arr.push({groupId:g.id,text,createdAt:Date.now()});writeLocal({offlineQueue:arr});input.value='';say('Offline: message queue में रखा गया।');return;}
    const set=await getDoc(doc(db,'pjmc_settings','banned_words'));const words=(set.exists()&&Array.isArray(set.data().words)?set.data().words:[]).map(x=>String(x).toLowerCase()).filter(Boolean);if(words.some(w=>text.toLowerCase().includes(w))){say('यह message banned-word filter से रोक दिया गया।');return;}
      const mentionAll=/(^|\s)@all(?:\b|$)/i.test(text);
      if(mentionAll&&groupMemberUids(g).length>32&&!isAdmin)throw new Error('32 से अधिक सदस्यों वाले group में @all केवल Admin इस्तेमाल कर सकता है।');
      const mentions=[];
      if(mentionAll){for(const member of groupMemberUids(g)){if(member!==uid)mentions.push(member);}}
      else{for(const s of students){const name=String(s.student_name||'').trim();if(name&&text.toLocaleLowerCase().includes('@'+name.toLocaleLowerCase()))mentions.push(`student_${s.id}`);}}
      const expiresDays=Number(g.disappearDays||0);const data={text:text.slice(0,4000),senderUid:uid,senderName:displayName,senderRole:isAdmin?'admin':'student',createdAt:serverTimestamp(),edited:false,mentionUids:[...new Set(mentions)],mentionAll,mentionOnlyNotification:mentions.length>0,viewOnce:!!once&&!!file,viewedByUids:[],type:file?'file':'text'};
      if(expiresDays===7||expiresDays===30)data.expiresAt=Timestamp.fromDate(new Date(Date.now()+expiresDays*86400000));
      const destination='group__'+g.id,ref=doc(collection(db,'pjmc_groups',g.id,'messages'));
      const summary=(text||'📎 '+(file?.name||'Attachment')).slice(0,180);
      const publish=async media=>{
        const payload={...data};
        if(media)Object.assign(payload,{fileUrl:media.url,fileName:media.name,fileSize:media.size,mime:media.mime});
        await setDoc(ref,payload);
        await updateDoc(doc(db,'pjmc_groups',g.id),{updatedAt:serverTimestamp(),lastMessage:summary,lastSenderUid:uid,lastSenderName:displayName}).catch(()=>{});
        const targets=groupMemberUids(g).filter(x=>x!==uid);
        if(targets.length)sendPush(targets,displayName,(text||'📎 Attachment').slice(0,140),destination,'message',{messageId:ref.id,mentionOnly:mentions.length>0?'1':'0'}).catch(()=>{});
      };
      if(file){
        if(!PJMCChatMedia.startTransfer({cid:destination,name:g.groupName||'ग्रुप',file,publish})){say('इस ग्रुप का पिछला अपलोड पूरा करें या रद्द करें।');return;}
      }else await publish(null);
      if(input.isConnected && state.activeGroup?.id===g.id){
        if(input.value.trim()===text)input.value='';
        if(state.draftFile===file){state.draftFile=null;state.viewOnce=false;const picker=body.querySelector('#pjpGroupFile');if(picker)picker.value='';
          const preview=body.querySelector('#pjpGroupFilePreview');if(preview)preview.textContent='';
          const view=body.querySelector('#pjpViewOnce');if(view){view.classList.remove('gold');view.textContent='1×';}
          const send=body.querySelector('#pjpSendGroup');if(send)send.textContent='➤';}
      }
    }catch(e){say('Message नहीं भेजा गया: '+(e.message||e));}finally{delete input.dataset.sending;}
  }
  async function uploadFile(file){const form=new FormData();form.append('file',file);const r=await fetch('upload_msg.php',{method:'POST',credentials:'same-origin',body:form});const d=await r.json();if(!r.ok||!d.success)throw new Error(d.message||'Upload failed');return d;}
  async function toggleStar(data){const key=`${data.scope}_${data.groupId||data.cid}_${data.messageId}_${uid}`.replace(/[^A-Za-z0-9_-]/g,'_');const ref=doc(db,'pjmc_starred',key);const existing=await getDoc(ref);if(existing.exists()){await deleteDoc(ref);say('Starred से हटाया गया।');}else{await setDoc(ref,{uid,scope:data.scope,groupId:data.groupId||'',cid:data.cid||'',messageId:data.messageId,text:String(data.text||'').slice(0,4000),senderName:data.senderName||'',createdAt:serverTimestamp(),originalCreatedAt:data.createdAt||null});say('Message starred हो गया।');}}
  async function togglePin(g,m){if(!isAdmin)throw new Error('Pin/unpin केवल admin कर सकता है।');const ref=doc(db,'pjmc_groups',g.id);const snap=await getDoc(ref);const arr=Array.isArray(snap.data()?.pinnedMessageIds)?snap.data().pinnedMessageIds:[];let next;if(arr.includes(m.id))next=arr.filter(x=>x!==m.id);else{if(arr.length>=3)throw new Error('एक group में अधिकतम 3 pinned messages रख सकते हैं।');next=[...arr,m.id];}await updateDoc(ref,{pinnedMessageIds:next,updatedAt:serverTimestamp()});say(next.includes(m.id)?'Message pin हुआ।':'Pin हटाया गया।');const fresh=await getDoc(ref);state.activeGroup={id:g.id,...fresh.data()};}
  async function showPinned(g){const ids=g.pinnedMessageIds||[];const items=state.messages.filter(m=>ids.includes(m.id));setContent(`<div class="pjp-toolbar"><button class="pjp-btn alt" id="pjpBackFromPins">← Chat</button><b>Pinned messages</b></div>${items.length?items.map(m=>`<div class="pjp-card"><p>${esc(m.text||m.fileName||'Media')}</p><div class="pjp-muted">${esc(m.senderName||memberName(m.senderUid))} · ${esc(safeTimestamp(m.createdAt))}</div><button class="pjp-btn alt" data-jump="${esc(m.id)}">Message पर जाएँ</button></div>`).join(''):empty('कोई pinned message नहीं है।')}`);body.querySelector('#pjpBackFromPins').onclick=()=>openGroup(g);body.querySelectorAll('[data-jump]').forEach(b=>b.onclick=()=>openGroup(g).then(()=>setTimeout(()=>body.querySelector('#pjpm-'+CSS.escape(b.dataset.jump))?.scrollIntoView({behavior:'smooth',block:'center'}),120)));}
  async function manageMembers(g){await ensureGroupAdmin();const current=new Set(groupMemberUids(g));const lines=students.map(s=>{const u=`student_${s.id}`;return `${current.has(u)?'[x]':'[ ]'} ${s.student_name||'Student'} | ${u}`;}).join('\n');const choices=prompt('Members बदलने के लिए student UID की comma-separated सूची लिखें। मौजूदा सदस्य सूची:\n'+lines.slice(0,3000),[...current].join(','));if(choices===null)return;const members=[...new Set(choices.split(',').map(x=>x.trim()).filter(x=>/^student_\d+$/.test(x)))];const allowed=new Set(students.map(s=>`student_${s.id}`));const valid=members.filter(x=>allowed.has(x));if(!valid.length)throw new Error('कम से कम एक valid student चुनें।');await updateDoc(doc(db,'pjmc_groups',g.id),{memberUids:valid,memberNames:valid.map(memberName),updatedAt:serverTimestamp()});say('Members updated.');await renderGroups();}

  async function renderSearch(){
    await fetchGroups();
    setContent(`<div class="pjp-toolbar"><h2 style="margin:0;flex:1">Search messages</h2></div><div class="pjp-card"><p class="pjp-muted">Groups के हाल के messages में खोजें (अधिकतम 10 हाल के groups, हर group से 20 messages)। पुराने/private legacy chats इस add-on search में शामिल नहीं हैं।</p><input class="pjp-input" id="pjpSearchTerm" placeholder="शब्द या वाक्य लिखें…"><button class="pjp-btn" id="pjpSearchGo" style="margin-top:8px">Search</button></div><div id="pjpSearchResults" style="margin-top:12px"></div>`);
    body.querySelector('#pjpSearchGo').onclick=async()=>{const term=body.querySelector('#pjpSearchTerm').value.trim().toLowerCase();const out=body.querySelector('#pjpSearchResults');if(term.length<2){out.innerHTML=empty('कम से कम 2 अक्षर लिखें।');return;}out.innerHTML=empty('Searching…');const hits=[];for(const g of [...state.groups].sort((a,b)=>millis(b.updatedAt)-millis(a.updatedAt)).slice(0,10)){try{const snap=await getDocs(query(collection(db,'pjmc_groups',g.id,'messages'),orderBy('createdAt','desc'),limit(20)));for(const d of snap.docs){const m=d.data();if(String(m.text||'').toLowerCase().includes(term)&&!(m.deletedForEveryone)){hits.push({g,m,id:d.id});}}}catch{}}
      out.innerHTML=hits.length?`<div class="pjp-grid">${hits.slice(0,100).map(h=>`<article class="pjp-card"><h3>${esc(h.g.groupName||'Group')}</h3><p>${esc(h.m.text||'')}</p><div class="pjp-muted">${esc(h.m.senderName||memberName(h.m.senderUid))} · ${esc(safeTimestamp(h.m.createdAt))}</div><button class="pjp-btn alt" data-search-group="${esc(h.g.id)}" style="margin-top:8px">Open group</button></article>`).join('')}</div>`:empty('कोई matching message नहीं मिला।');out.querySelectorAll('[data-search-group]').forEach(b=>b.onclick=()=>{const g=state.groups.find(x=>x.id===b.dataset.searchGroup);if(g)openGroup(g);});
    };
  }

  async function renderStarred(){
    const snap=await getDocs(query(collection(db,'pjmc_starred'),where('uid','==',uid),limit(200)));const arr=snap.docs.map(d=>({id:d.id,...d.data()}));
    setContent(`<div class="pjp-toolbar"><h2 style="margin:0">Starred messages</h2><span class="pjp-muted">इस device/account के लिए synced</span></div><div class="pjp-grid">${arr.length?arr.map(m=>`<article class="pjp-card"><p>${esc(m.text||'Media')}</p><div class="pjp-muted">${esc(m.senderName||'')} · ${esc(m.groupId?'Group message':'Chat message')} · ${esc(safeTimestamp(m.originalCreatedAt||m.createdAt))}</div><div style="margin-top:9px"><button class="pjp-btn alt" data-unstar="${esc(m.id)}">☆ Unstar</button>${m.cid?` <button class="pjp-btn" data-open-legacy="${esc(m.cid)}">Open chat</button>`:''}</div></article>`).join(''):empty('अभी कोई starred message नहीं है।')}</div>`);
    body.querySelectorAll('[data-unstar]').forEach(b=>b.onclick=async()=>{await deleteDoc(doc(db,'pjmc_starred',b.dataset.unstar));renderStarred().catch(e=>say(e.message));});
    body.querySelectorAll('[data-open-legacy]').forEach(b=>b.onclick=()=>{location.href=location.pathname+'?cid='+encodeURIComponent(b.dataset.openLegacy);});
  }
  async function renderPolls(){
    if(isAdmin && !state.groups.length)await fetchGroups();
    const snap=isAdmin?await getDocs(query(collection(db,'pjmc_polls'),limit(15))):await getDocs(query(collection(db,'pjmc_polls'),where('visibleToUids','array-contains',uid),limit(15)));
    const list=snap.docs.map(d=>({id:d.id,...d.data()})).sort((a,b)=>millis(b.createdAt)-millis(a.createdAt));
    setContent(`<div class="pjp-toolbar"><h2 style="margin:0;flex:1">Polls</h2>${isAdmin?'<button class="pjp-btn gold" id="pjpNewPoll">+ Create poll</button>':''}</div><div id="pjpPollForm"></div><div class="pjp-grid" id="pjpPollList">${list.length?list.map(p=>`<article class="pjp-card" data-poll="${esc(p.id)}"><h3>${esc(p.question||'Poll')}</h3><div class="pjp-muted">${esc(p.groupName||'PJMC Poll')} · ${p.anonymous?'Voter names hidden in this UI (not secure anonymity)':'Voter names are not displayed in this panel'} · ${p.closed?'Closed':(millis(p.closesAt)&&millis(p.closesAt)<Date.now()?'Time over':'Open')}</div><div class="pjp-poll-options" id="pollopts-${esc(p.id)}">Loading results…</div><div class="pjp-row" style="margin-top:9px">${!p.closed&&!(millis(p.closesAt)&&millis(p.closesAt)<Date.now())?`<button class="pjp-btn" data-vote="${esc(p.id)}">Vote</button>`:''}${isAdmin&&p.createdByUid===uid&&!p.closed&&Date.now()-millis(p.createdAt)<=15*60*1000?`<button class="pjp-btn alt" data-edit-poll="${esc(p.id)}">Edit question</button>`:''}${isAdmin&&!p.closed?`<button class="pjp-btn alt" data-close-poll="${esc(p.id)}">Close poll</button>`:''}</div></article>`).join(''):empty('कोई poll नहीं है।')}</div>`);
    body.querySelector('#pjpNewPoll')?.addEventListener('click',showPollForm);
    for(const p of list)loadPollResults(p).catch(()=>{});
    body.querySelectorAll('[data-vote]').forEach(b=>b.onclick=()=>votePoll(list.find(p=>p.id===b.dataset.vote)));
    body.querySelectorAll('[data-close-poll]').forEach(b=>b.onclick=async()=>{await updateDoc(doc(db,'pjmc_polls',b.dataset.closePoll),{closed:true,closedByUid:uid,closedAt:serverTimestamp()});say('Poll बंद हो गया।');renderPolls().catch(e=>say(e.message));});
    body.querySelectorAll('[data-edit-poll]').forEach(b=>b.onclick=async()=>{try{const p=list.find(x=>x.id===b.dataset.editPoll);if(!p||p.createdByUid!==uid)throw new Error('केवल poll बनाने वाला व्यक्ति edit कर सकता है।');if(Date.now()-millis(p.createdAt)>15*60*1000)throw new Error('Poll question केवल 15 मिनट के भीतर edit हो सकता है।');const question=prompt('Poll question edit करें',p.question||'');if(question===null)return;const clean=question.trim();if(clean.length<3||clean.length>300)throw new Error('Question 3–300 अक्षरों का रखें।');await updateDoc(doc(db,'pjmc_polls',p.id),{question:clean,edited:true,editedAt:serverTimestamp()});say('Poll question edit हो गया।');renderPolls().catch(e=>say(e.message));}catch(e){say(e.message||'Poll edit नहीं हुआ।');}});
  }
  function showPollForm(){const target=body.querySelector('#pjpPollForm');target.innerHTML=`<div class="pjp-card" style="margin-bottom:12px"><h3>Create poll</h3><input class="pjp-input" id="pjpPollQ" placeholder="Question" maxlength="300"><textarea class="pjp-textarea" id="pjpPollOptions" placeholder="हर line में एक option (2–12 options)"></textarea><div class="pjp-grid"><label class="pjp-checkrow"><input type="checkbox" id="pjpPollMulti"> Multiple answers</label><label class="pjp-checkrow"><input type="checkbox" id="pjpPollAnon"> Anonymous result display</label><label>Close time (optional)<input class="pjp-input" type="datetime-local" id="pjpPollClose"></label><label>Group<select class="pjp-select" id="pjpPollGroup"><option value="">Choose group</option>${state.groups.map(g=>`<option value="${esc(g.id)}">${esc(g.groupName)}</option>`).join('')}</select></label></div><div class="pjp-row" style="margin-top:8px"><button class="pjp-btn" id="pjpPollSave">Publish poll</button><button class="pjp-btn alt" id="pjpPollCancel">Cancel</button></div></div>`;
    target.querySelector('#pjpPollCancel').onclick=()=>target.innerHTML='';target.querySelector('#pjpPollSave').onclick=async()=>{try{await ensureGroupAdmin();const question=target.querySelector('#pjpPollQ').value.trim(),options=[...new Set(target.querySelector('#pjpPollOptions').value.split('\n').map(x=>x.trim()).filter(Boolean))];if(question.length<3||options.length<2||options.length>12)throw new Error('Question लिखें और 2–12 अलग-अलग options दें।');const gid=target.querySelector('#pjpPollGroup').value;let g=null;if(gid)g=state.groups.find(x=>x.id===gid)||null;if(!g)throw new Error('एक group चुनें ताकि poll सही विद्यार्थियों को दिखे।');const close=target.querySelector('#pjpPollClose').value;const data={question,options,multiple:target.querySelector('#pjpPollMulti').checked,anonymous:target.querySelector('#pjpPollAnon').checked,groupId:g.id,groupName:g.groupName,visibleToUids:groupMemberUids(g),createdByUid:uid,createdAt:serverTimestamp(),closed:false};if(close){const dt=new Date(close);if(Number.isNaN(dt.getTime())||dt.getTime()<=Date.now())throw new Error('Closing time भविष्य का होना चाहिए।');data.closesAt=Timestamp.fromDate(dt);}await addDoc(collection(db,'pjmc_polls'),data);say('Poll publish हो गया।');renderPolls().catch(e=>say(e.message));}catch(e){say(e.message);}};
  }
  async function loadPollResults(p){const host=body.querySelector(`#pollopts-${CSS.escape(p.id)}`);if(!host)return;const votesRef=collection(db,'pjmc_polls',p.id,'votes');const counts=await Promise.all(p.options.map((_,i)=>getCountFromServer(query(votesRef,where('options','array-contains',i))).then(s=>s.data().count).catch(()=>0)));const total=(await getCountFromServer(votesRef)).data().count;const mine=await getDoc(doc(db,'pjmc_polls',p.id,'votes',uid));const mineOptions=mine.exists()?(mine.data().options||[]):[];const isClosed=!!p.closed||(millis(p.closesAt)>0&&millis(p.closesAt)<Date.now());host.innerHTML=p.options.map((o,i)=>`<label class="pjp-option"><input type="${p.multiple?'checkbox':'radio'}" name="vote-${esc(p.id)}" value="${i}" ${mineOptions.includes(i)?'checked':''} ${isClosed?'disabled':''}><span class="pjp-grow">${esc(o)}<div class="pjp-bar"><span style="width:${total?Math.round(counts[i]/total*100):0}%"></span></div><small class="pjp-muted">${counts[i]} vote · ${total?Math.round(counts[i]/total*100):0}%</small></span></label>`).join('')+`<div class="pjp-muted">${total} total responses</div>`;}
  async function votePoll(p){if(!p)return;try{if(p.closed||(millis(p.closesAt)&&millis(p.closesAt)<Date.now()))throw new Error('Poll बंद हो चुका है।');const opts=[...body.querySelectorAll(`#pollopts-${CSS.escape(p.id)} input:checked`)].map(x=>Number(x.value));if(!opts.length)throw new Error('पहले option चुनें।');if(!p.multiple&&opts.length>1)throw new Error('एक ही option चुनें।');await setDoc(doc(db,'pjmc_polls',p.id,'votes',uid),{uid,options:opts,updatedAt:serverTimestamp()},{merge:true});say('आपका vote save हो गया।');await loadPollResults(p);}catch(e){say(e.message);}}

  async function renderEvents(){if(isAdmin && !state.groups.length)await fetchGroups();const snap=isAdmin?await getDocs(query(collection(db,'pjmc_events'),limit(100))):await getDocs(query(collection(db,'pjmc_events'),where('visibleToUids','array-contains',uid),limit(60)));const list=snap.docs.map(d=>({id:d.id,...d.data()})).sort((a,b)=>millis(a.startsAt)-millis(b.startsAt));const upcoming=list.filter(e=>millis(e.startsAt)>=Date.now()&&millis(e.startsAt)<Date.now()+86400000);setContent(`<div class="pjp-toolbar"><h2 style="margin:0;flex:1">Events & Reminders</h2>${isAdmin?'<button class="pjp-btn gold" id="pjpNewEvent">+ New event</button>':''}</div>${upcoming.length?`<div class="pjp-notice">🔔 अगले 24 घंटे में ${upcoming.length} event है: ${upcoming.map(e=>esc(e.title)).join(', ')}. Reminder इस in-app screen में दिखेगा।</div>`:''}<div id="pjpEventForm"></div><div class="pjp-grid">${list.length?list.map(e=>`<article class="pjp-card"><h3>${esc(e.title)}</h3><p>${esc(e.description||'')}</p><div class="pjp-muted">${esc(when(e.startsAt))} · ${esc(e.place||'स्थान तय नहीं')}</div><div class="pjp-row" style="margin-top:9px"><button class="pjp-btn" data-rsvp="${esc(e.id)}" data-answer="yes">आऊँगा</button><button class="pjp-btn alt" data-rsvp="${esc(e.id)}" data-answer="no">नहीं आऊँगा</button>${isAdmin?`<button class="pjp-btn alt" data-event-delete="${esc(e.id)}">Delete</button>`:''}</div></article>`).join(''):empty('अभी कोई event नहीं है।')}</div>`);body.querySelector('#pjpNewEvent')?.addEventListener('click',showEventForm);body.querySelectorAll('[data-rsvp]').forEach(b=>b.onclick=async()=>{try{await setDoc(doc(db,'pjmc_events',b.dataset.rsvp,'rsvps',uid),{uid,answer:b.dataset.answer,updatedAt:serverTimestamp()},{merge:true});say(b.dataset.answer==='yes'?'RSVP: आऊँगा':'RSVP: नहीं आऊँगा');}catch(e){say(e.message);}});body.querySelectorAll('[data-event-delete]').forEach(b=>b.onclick=async()=>{if(confirm('इस event को delete करें?')){await deleteDoc(doc(db,'pjmc_events',b.dataset.eventDelete));renderEvents().catch(e=>say(e.message));}});}
  function showEventForm(){const f=body.querySelector('#pjpEventForm');f.innerHTML=`<div class="pjp-card" style="margin-bottom:12px"><h3>New event</h3><input class="pjp-input" id="pjpEventTitle" placeholder="Event title"><textarea class="pjp-textarea" id="pjpEventDesc" placeholder="Details"></textarea><div class="pjp-grid"><label>Date/time<input class="pjp-input" type="datetime-local" id="pjpEventDate"></label><label>Place<input class="pjp-input" id="pjpEventPlace" placeholder="स्थान"></label><label>Group<select class="pjp-select" id="pjpEventGroup"><option value="">Choose group</option>${state.groups.map(g=>`<option value="${esc(g.id)}">${esc(g.groupName)}</option>`).join('')}</select></label></div><button class="pjp-btn" id="pjpEventSave" style="margin-top:8px">Publish event</button> <button class="pjp-btn alt" id="pjpEventCancel">Cancel</button></div>`;f.querySelector('#pjpEventCancel').onclick=()=>f.innerHTML='';f.querySelector('#pjpEventSave').onclick=async()=>{try{await ensureGroupAdmin();const title=f.querySelector('#pjpEventTitle').value.trim(),dt=new Date(f.querySelector('#pjpEventDate').value),g=state.groups.find(x=>x.id===f.querySelector('#pjpEventGroup').value);if(!title||Number.isNaN(dt.getTime())||dt.getTime()<Date.now())throw new Error('Title और future date/time जरूरी है।');if(!g)throw new Error('Group चुनें।');await addDoc(collection(db,'pjmc_events'),{title,description:f.querySelector('#pjpEventDesc').value.trim().slice(0,2000),startsAt:Timestamp.fromDate(dt),place:f.querySelector('#pjpEventPlace').value.trim().slice(0,180),groupId:g.id,visibleToUids:groupMemberUids(g),createdByUid:uid,createdAt:serverTimestamp()});say('Event publish हुआ।');renderEvents().catch(e=>say(e.message));}catch(e){say(e.message);}};}

  async function renderHomework(){const snap=isAdmin?await getDocs(query(collection(db,'pjmc_homework'),limit(100))):await getDocs(query(collection(db,'pjmc_homework'),where('visibleToUids','array-contains',uid),limit(60)));const list=snap.docs.map(d=>({id:d.id,...d.data()})).sort((a,b)=>millis(b.createdAt)-millis(a.createdAt));setContent(`<div class="pjp-toolbar"><h2 style="margin:0;flex:1">Homework</h2>${isAdmin?'<button class="pjp-btn gold" id="pjpNewHomework">+ Homework दें</button>':''}</div><div id="pjpHomeworkForm"></div><div class="pjp-grid">${list.length?list.map(h=>`<article class="pjp-card"><h3>${esc(h.title)}</h3><p>${esc(h.description||'')}</p><div class="pjp-muted">${esc(h.className||'Class group')} · Due: ${esc(h.dueAt?when(h.dueAt):'तारीख नहीं')} ${h.attachmentUrl?`· <a href="${esc(h.attachmentUrl)}" target="_blank" rel="noopener">Attachment</a>`:''}</div>${!isAdmin?`<div class="pjp-row" style="margin-top:8px"><input class="pjp-input" type="file" accept="image/*,.pdf" data-homework-file="${esc(h.id)}"><button class="pjp-btn" data-submit-homework="${esc(h.id)}">Jama kiya</button></div>`:`<button class="pjp-btn alt" data-view-submissions="${esc(h.id)}" style="margin-top:8px">Submission list</button>`}<div id="substat-${esc(h.id)}" class="pjp-muted" style="margin-top:7px"></div></article>`).join(''):empty('अभी homework नहीं आया है।')}</div>`);body.querySelector('#pjpNewHomework')?.addEventListener('click',showHomeworkForm);body.querySelectorAll('[data-submit-homework]').forEach(b=>b.onclick=async()=>{const id=b.dataset.submitHomework,file=body.querySelector(`[data-homework-file="${CSS.escape(id)}"]`)?.files?.[0];try{let attachmentUrl='';if(file){const up=await uploadFile(file);attachmentUrl=up.url;}await setDoc(doc(db,'pjmc_homework',id,'submissions',uid),{uid,studentName:displayName,submitted:true,attachmentUrl,submittedAt:serverTimestamp()},{merge:true});say('Homework submitted marked.');}catch(e){say(e.message);}});body.querySelectorAll('[data-view-submissions]').forEach(b=>b.onclick=async()=>{try{const h=list.find(x=>x.id===b.dataset.viewSubmissions);const ss=await getDocs(query(collection(db,'pjmc_homework',b.dataset.viewSubmissions,'submissions'),limit(300)));const seen=new Set(ss.docs.map(d=>d.id));const roster=students.filter(s=>h&&Array.isArray(h.visibleToUids)&&h.visibleToUids.includes(`student_${s.id}`));const rows=roster.map(s=>`${seen.has(`student_${s.id}`)?'✅ जमा':'⬜ बाकी'} — ${s.student_name||'Student'}`);alert(`${h?.title||'Homework'}\n${rows.join('\n')||ss.docs.map(d=>`✅ जमा — ${d.data().studentName||d.id}`).join('\n')||'इस क्लास की student list नहीं मिली।'}`);}catch(e){say(e.message);}});if(isAdmin){for(const h of list){try{const sub=await getCountFromServer(collection(db,'pjmc_homework',h.id,'submissions'));const el=body.querySelector(`#substat-${CSS.escape(h.id)}`);if(el)el.textContent=`${sub.data().count} submitted`; }catch{}}}
  }
  function showHomeworkForm(){const f=body.querySelector('#pjpHomeworkForm');const classOptions=[...new Set(students.map(classLabel).filter(Boolean))].sort().map(c=>`<option>${esc(c)}</option>`).join('');f.innerHTML=`<div class="pjp-card" style="margin-bottom:12px"><h3>Homework</h3><input class="pjp-input" id="pjpHwTitle" placeholder="Homework title"><textarea class="pjp-textarea" id="pjpHwDesc" placeholder="Question / instructions"></textarea><div class="pjp-grid"><label>Class<select class="pjp-select" id="pjpHwClass"><option value="">Select class</option>${classOptions}</select></label><label>Due date<input class="pjp-input" type="datetime-local" id="pjpHwDue"></label><label>Attachment<input class="pjp-input" type="file" id="pjpHwFile" accept="image/*,.pdf"></label></div><button class="pjp-btn" id="pjpHwSave" style="margin-top:8px">Send homework</button> <button class="pjp-btn alt" id="pjpHwCancel">Cancel</button></div>`;f.querySelector('#pjpHwCancel').onclick=()=>f.innerHTML='';f.querySelector('#pjpHwSave').onclick=async()=>{try{await ensureGroupAdmin();const title=f.querySelector('#pjpHwTitle').value.trim(),className=f.querySelector('#pjpHwClass').value;if(!title||!className)throw new Error('Title और Class चुनें।');const members=students.filter(s=>classLabel(s)===className).map(s=>`student_${s.id}`);if(!members.length)throw new Error('इस class में student नहीं मिले।');const due=f.querySelector('#pjpHwDue').value;let attachmentUrl='';const file=f.querySelector('#pjpHwFile').files?.[0];if(file)attachmentUrl=(await uploadFile(file)).url;const data={title,description:f.querySelector('#pjpHwDesc').value.trim().slice(0,4000),className,visibleToUids:members,createdByUid:uid,createdAt:serverTimestamp(),attachmentUrl};if(due){const dt=new Date(due);if(Number.isNaN(dt.getTime()))throw new Error('Due date जाँचें।');data.dueAt=Timestamp.fromDate(dt);}await addDoc(collection(db,'pjmc_homework'),data);say('Homework भेज दिया गया।');renderHomework().catch(e=>say(e.message));}catch(e){say(e.message);}};}

  async function renderDoubts(){const snap=isAdmin?await getDocs(query(collection(db,'pjmc_doubts'),limit(100))):await getDocs(query(collection(db,'pjmc_doubts'),where('studentUid','==',uid),limit(80)));const arr=snap.docs.map(d=>({id:d.id,...d.data()})).sort((a,b)=>millis(b.createdAt)-millis(a.createdAt));setContent(`<div class="pjp-toolbar"><h2 style="margin:0;flex:1">Doubt Box</h2>${!isAdmin?'<button class="pjp-btn gold" id="pjpNewDoubt">+ Doubt भेजें</button>':''}</div><div id="pjpDoubtForm"></div><div class="pjp-grid">${arr.length?arr.map(d=>`<article class="pjp-card"><div class="pjp-row"><h3 class="pjp-grow">${esc(d.subject||'Doubt')}</h3><span class="pjp-chip">${esc(d.status||'Open')}</span></div><p>${esc(d.text||'')}</p>${d.photoUrl?`<a href="${esc(d.photoUrl)}" target="_blank" rel="noopener"><img src="${esc(d.photoUrl)}" alt="Doubt image" style="max-width:200px;max-height:180px;border-radius:9px"></a>`:''}<div class="pjp-muted">${esc(d.studentName||'Student')} · ${esc(safeTimestamp(d.createdAt))}</div>${d.answer?`<div class="pjp-success"><b>Teacher answer:</b><br>${esc(d.answer)}</div>`:''}${isAdmin?`<textarea class="pjp-textarea" data-answer-text="${esc(d.id)}" placeholder="Teacher answer">${esc(d.answer||'')}</textarea><div class="pjp-row"><select class="pjp-select" data-doubt-status="${esc(d.id)}"><option ${d.status==='Open'?'selected':''}>Open</option><option ${d.status==='Answered'?'selected':''}>Answered</option><option ${d.status==='Solved'?'selected':''}>Solved</option></select><button class="pjp-btn" data-doubt-save="${esc(d.id)}">Save answer</button></div>`:''}</article>`).join(''):empty('कोई doubt नहीं है।')}</div>`);body.querySelector('#pjpNewDoubt')?.addEventListener('click',showDoubtForm);body.querySelectorAll('[data-doubt-save]').forEach(b=>b.onclick=async()=>{try{await ensureGroupAdmin();const id=b.dataset.doubtSave,answer=body.querySelector(`[data-answer-text="${CSS.escape(id)}"]`).value.trim(),status=body.querySelector(`[data-doubt-status="${CSS.escape(id)}"]`).value;await updateDoc(doc(db,'pjmc_doubts',id),{answer:answer.slice(0,4000),status,answeredByUid:uid,updatedAt:serverTimestamp()});say('Doubt update हुई।');renderDoubts().catch(e=>say(e.message));}catch(e){say(e.message);}});}
  function showDoubtForm(){const f=body.querySelector('#pjpDoubtForm');f.innerHTML=`<div class="pjp-card" style="margin-bottom:12px"><h3>अपना doubt भेजें</h3><input class="pjp-input" id="pjpDoubtSubject" placeholder="Subject / Chapter"><textarea class="pjp-textarea" id="pjpDoubtText" placeholder="सवाल लिखें" maxlength="4000"></textarea><label>Photo (optional)<input class="pjp-input" type="file" id="pjpDoubtPhoto" accept="image/*"></label><button class="pjp-btn" id="pjpDoubtSend" style="margin-top:8px">Send doubt</button> <button class="pjp-btn alt" id="pjpDoubtCancel">Cancel</button></div>`;f.querySelector('#pjpDoubtCancel').onclick=()=>f.innerHTML='';f.querySelector('#pjpDoubtSend').onclick=async()=>{try{const text=f.querySelector('#pjpDoubtText').value.trim();if(!text&&!f.querySelector('#pjpDoubtPhoto').files?.[0])throw new Error('Question लिखें या photo चुनें।');let photoUrl='';const file=f.querySelector('#pjpDoubtPhoto').files?.[0];if(file)photoUrl=(await uploadFile(file)).url;await addDoc(collection(db,'pjmc_doubts'),{studentUid:uid,studentName:displayName,subject:f.querySelector('#pjpDoubtSubject').value.trim().slice(0,120),text:text.slice(0,4000),photoUrl,status:'Open',createdAt:serverTimestamp()});say('Doubt teacher को भेज दिया गया।');renderDoubts().catch(e=>say(e.message));}catch(e){say(e.message);}};}

  async function renderSafety(){const blocked=readLocal().blockedUids||[];const bannedSnap=await getDoc(doc(db,'pjmc_settings','banned_words'));const words=bannedSnap.exists()&&Array.isArray(bannedSnap.data().words)?bannedSnap.data().words:[];const reports=isAdmin?await getDocs(query(collection(db,'pjmc_reports'),limit(100))):null;const list=reports?reports.docs.map(d=>({id:d.id,...d.data()})).filter(x=>x.status!=='reviewed'):[];setContent(`<div class="pjp-grid"><article class="pjp-card"><h3>Block user (Groups)</h3><p class="pjp-muted">Blocked sender के messages इस panel में छिपेंगे। यह मौजूदा private-chat approvals को नहीं बदलता।</p><input class="pjp-input" id="pjpBlockUid" placeholder="student_123"><button class="pjp-btn" id="pjpBlockSave" style="margin-top:8px">Block / Unblock</button><div style="margin-top:8px">${blocked.length?blocked.map(x=>`<span class="pjp-chip">${esc(x)}</span>`).join(''): '<span class="pjp-muted">कोई blocked user नहीं है।</span>'}</div></article>${isAdmin?`<article class="pjp-card"><h3>Banned words</h3><p class="pjp-muted">एक line में एक शब्द। App भेजने से पहले message रोकता है; client-side filter अकेले secure enforcement नहीं है।</p><textarea class="pjp-textarea" id="pjpBannedWords">${esc(words.join('\n'))}</textarea><button class="pjp-btn" id="pjpSaveWords" style="margin-top:8px">Save filter</button></article>`:''}<article class="pjp-card"><h3>Safety reports</h3><p class="pjp-muted">Reports pending: ${isAdmin?list.length:'Admin-only view'}</p>${isAdmin?(list.length?list.map(r=>`<div class="pjp-option"><div class="pjp-grow"><b>${esc(r.reason||'Report')}</b><div>${esc(r.messageText||'')}</div><small>${esc(r.reporterUid||'')} · ${esc(safeTimestamp(r.createdAt))}</small></div><button class="pjp-mini" data-review-report="${esc(r.id)}">Reviewed</button></div>`).join(''):empty('कोई pending report नहीं है।')):'आप किसी group message पर Report दबाकर admin को report भेज सकते हैं।'}</article></div>`);body.querySelector('#pjpBlockSave').onclick=()=>{const u=body.querySelector('#pjpBlockUid').value.trim();if(!/^student_\d+$/.test(u)||u===uid){say('Valid दूसरे student UID डालें।');return;}const arr=new Set(readLocal().blockedUids||[]);arr.has(u)?arr.delete(u):arr.add(u);writeLocal({blockedUids:[...arr]});say(arr.has(u)?'Blocked':'Unblocked');renderSafety().catch(e=>say(e.message));};body.querySelector('#pjpSaveWords')?.addEventListener('click',async()=>{try{await ensureGroupAdmin();const words=[...new Set(body.querySelector('#pjpBannedWords').value.split('\n').map(x=>x.trim()).filter(Boolean).slice(0,200))];await setDoc(doc(db,'pjmc_settings','banned_words'),{words,updatedByUid:uid,updatedAt:serverTimestamp()});say('Banned-word list save हुई।');}catch(e){say(e.message);}});body.querySelectorAll('[data-review-report]').forEach(b=>b.onclick=async()=>{await updateDoc(doc(db,'pjmc_reports',b.dataset.reviewReport),{status:'reviewed',reviewedByUid:uid,reviewedAt:serverTimestamp()});renderSafety().catch(e=>say(e.message));});}
  async function reportMessage(g,m){const reason=prompt('Report reason लिखें (spam / bullying / inappropriate / other):','inappropriate');if(reason===null)return;await addDoc(collection(db,'pjmc_reports'),{reporterUid:uid,reporterName:displayName,groupId:g.id,messageId:m.id,messageText:String(m.text||'').slice(0,1000),senderUid:m.senderUid,reason:reason.slice(0,160),status:'pending',createdAt:serverTimestamp()});say('Report Admin को भेजी गई।');}

  async function renderSettings(){const s=readLocal();const lockOn=!!s.pinHash;setContent(`<div class="pjp-grid"><article class="pjp-card"><h3>Do Not Disturb</h3><p class="pjp-muted">यह setting save होती है। मौजूदा notification system के sound/badges से अभी wired नहीं है; push code नहीं बदलेगा।</p><div class="pjp-grid"><label>Start<input type="time" class="pjp-input" id="pjpDndStart" value="${esc(s.dndStart||'21:00')}"></label><label>End<input type="time" class="pjp-input" id="pjpDndEnd" value="${esc(s.dndEnd||'07:00')}"></label></div><button class="pjp-btn" id="pjpSaveDnd" style="margin-top:8px">Save DND hours</button></article><article class="pjp-card"><h3>Chat lock PIN</h3><p class="pjp-muted">PIN केवल इस browser/device के Groups स्क्रीन को lock करता है। यह server-side authentication का विकल्प नहीं है।</p><span class="pjp-chip">${lockOn?'PIN set':'PIN not set'}</span><div class="pjp-row" style="margin-top:8px"><button class="pjp-btn" id="pjpSetPin">${lockOn?'Change PIN':'Set PIN'}</button>${lockOn?'<button class="pjp-btn alt" id="pjpRemovePin">Remove PIN</button>':''}</div></article><article class="pjp-card"><h3>Quick replies</h3><p class="pjp-muted">Group chat में message composer से इस्तेमाल करने के लिए templates save करें।</p><textarea class="pjp-textarea" id="pjpQuickReplies">${esc((s.quickReplies||['शाबाश! ऐसे ही मेहनत करते रहो।','समझ गया।','कृपया दोबारा समझाइए।']).join('\n'))}</textarea><button class="pjp-btn" id="pjpSaveQuick" style="margin-top:8px">Save replies</button></article><article class="pjp-card"><h3>Message retention</h3><p class="pjp-muted">Group chat में disappearing messages: off, 7 days या 30 days। Cleanup opening पर client-side होता है और backup/screenshot को नहीं रोकता।</p>${isAdmin?`<select class="pjp-select" id="pjpRetentionGroup"><option value="">Select group</option>${state.groups.map(g=>`<option value="${esc(g.id)}">${esc(g.groupName)}</option>`).join('')}</select><select class="pjp-select" id="pjpRetention"><option value="0">Off</option><option value="7">7 days</option><option value="30">30 days</option></select><button class="pjp-btn" id="pjpSaveRetention" style="margin-top:8px">Save retention</button>`:'<span class="pjp-muted">Retention changes Admin करता है।</span>'}</article></div>`);body.querySelector('#pjpSaveDnd').onclick=()=>{writeLocal({dndStart:body.querySelector('#pjpDndStart').value,dndEnd:body.querySelector('#pjpDndEnd').value});say('DND hours saved.');};body.querySelector('#pjpSetPin').onclick=async()=>{const a=prompt('4–12 digit PIN डालें');if(a===null)return;if(!/^\d{4,12}$/.test(a))return say('PIN 4–12 digits का होना चाहिए।');const b=prompt('PIN फिर से डालें');if(a!==b)return say('PIN match नहीं हुआ।');const hash=await hashPin(a);writeLocal({pinHash:hash});state.locked=true;state.lockOpen=true;say('PIN set हो गया।');};body.querySelector('#pjpRemovePin')?.addEventListener('click',()=>{if(prompt('Current PIN डालें')===null)return;const s=readLocal();hashPin(prompt('Current PIN दोबारा डालें')||'').then(h=>{if(h===s.pinHash){writeLocal({pinHash:''});state.locked=false;say('PIN हट गया।');}else say('गलत PIN।');});});body.querySelector('#pjpSaveQuick').onclick=()=>{writeLocal({quickReplies:[...new Set(body.querySelector('#pjpQuickReplies').value.split('\n').map(x=>x.trim()).filter(Boolean).slice(0,30))]});say('Quick replies save हुए।');};body.querySelector('#pjpSaveRetention')?.addEventListener('click',async()=>{try{await ensureGroupAdmin();const gid=body.querySelector('#pjpRetentionGroup').value,days=Number(body.querySelector('#pjpRetention').value);if(!gid)throw new Error('Group चुनें।');await updateDoc(doc(db,'pjmc_groups',gid),{disappearDays:[0,7,30].includes(days)?days:0,updatedAt:serverTimestamp()});say('Retention setting updated.');}catch(e){say(e.message);}});}
  async function renderAdmin(){const specs=[['Groups','pjmc_groups'],['Polls','pjmc_polls'],['Events','pjmc_events'],['Homework','pjmc_homework'],['Doubts','pjmc_doubts'],['Reports','pjmc_reports']];const counts={};for(const [k,c] of specs){try{const s=await getCountFromServer(collection(db,c));counts[k]=s.data().count;}catch{counts[k]='—';}}const reports=await getCountFromServer(query(collection(db,'pjmc_reports'),where('status','==','pending'))).catch(()=>null);const pending=reports?reports.data().count:'—';setContent(`<div class="pjp-toolbar"><h2 style="margin:0;flex:1">Admin dashboard</h2><button class="pjp-btn gold" id="pjpExportCsv">Export summary CSV</button></div><div class="pjp-grid">${specs.map(([k])=>`<article class="pjp-card"><div class="pjp-muted">${esc(k)}</div><div class="pjp-stat">${esc(counts[k])}</div></article>`).join('')}<article class="pjp-card"><div class="pjp-muted">Pending reports</div><div class="pjp-stat">${esc(pending)}</div></article></div><div class="pjp-notice" style="margin-top:12px">ऊपर के collection counts Firestore aggregate count से आते हैं। Active users today की संख्या यहाँ नहीं दिखाई जाती, क्योंकि मौजूदा presence data का retention/shape अलग से verify करना होगा.</div><div class="pjp-card"><h3>Student-to-student control</h3><p class="pjp-muted">यह toggle Groups पर लागू है; पुराने <code>chat_requests/approvals</code> logic को नहीं बदलता।</p><label class="pjp-checkrow"><input type="checkbox" id="pjpStudentChatToggle"> Student group messaging allowed</label><button class="pjp-btn" id="pjpSaveControl">Save control</button></div>`);const set=await getDoc(doc(db,'pjmc_settings','global'));body.querySelector('#pjpStudentChatToggle').checked=set.exists()?set.data().studentGroupChatEnabled!==false:true;body.querySelector('#pjpSaveControl').onclick=async()=>{try{await setDoc(doc(db,'pjmc_settings','global'),{studentGroupChatEnabled:body.querySelector('#pjpStudentChatToggle').checked,updatedByUid:uid,updatedAt:serverTimestamp()},{merge:true});say('Group control save हुआ।');}catch(e){say(e.message);}};body.querySelector('#pjpExportCsv').onclick=()=>{const rows=[['Metric','Count'],...Object.entries(counts),['Pending reports',pending]];downloadCsv('pjmc-admin-summary.csv',rows);};}
  function downloadCsv(filename,rows){const csv=rows.map(row=>row.map(v=>'"'+String(v??'').replaceAll('"','""')+'"').join(',')).join('\r\n');const a=document.createElement('a');a.href=URL.createObjectURL(new Blob(['\ufeff'+csv],{type:'text/csv;charset=utf-8'}));a.download=filename;a.click();setTimeout(()=>URL.revokeObjectURL(a.href),1000);}
  async function hashPin(pin){const buf=await crypto.subtle.digest('SHA-256',new TextEncoder().encode('pjmc-tools:'+uid+':'+pin));return [...new Uint8Array(buf)].map(x=>x.toString(16).padStart(2,'0')).join('');}
  async function renderLock(){setContent(`<div class="pjp-card" style="max-width:420px;margin:40px auto"><h2>🔒 Chat Lock</h2><p>PIN डालकर unlock करें।</p><input class="pjp-input" id="pjpUnlockPin" type="password" inputmode="numeric" maxlength="12" placeholder="PIN"><button class="pjp-btn" id="pjpUnlock" style="margin-top:9px;width:100%">Unlock</button></div>`);body.querySelector('#pjpUnlock').onclick=async()=>{const pin=body.querySelector('#pjpUnlockPin').value,s=readLocal(),h=await hashPin(pin);if(!s.pinHash||h===s.pinHash){state.lockOpen=true;state.locked=false;loadTab(state.tab);}else say('गलत PIN।');};}
  async function flushOfflineQueue(){const s=readLocal(),queueItems=s.offlineQueue||[];if(!queueItems.length||!navigator.onLine)return;const remain=[];for(const item of queueItems){try{const group=await getDoc(doc(db,'pjmc_groups',item.groupId));if(!group.exists())continue;const g={id:group.id,...group.data()};if(!canViewGroup(g)||!canSendGroup(g)){remain.push(item);continue;}await addDoc(collection(db,'pjmc_groups',g.id,'messages'),{text:String(item.text||'').slice(0,4000),senderUid:uid,senderName:displayName,senderRole:isAdmin?'admin':'student',createdAt:serverTimestamp(),offlineRetry:true});await updateDoc(doc(db,'pjmc_groups',g.id),{lastMessage:String(item.text||'').slice(0,160),lastSenderUid:uid,lastSenderName:displayName,updatedAt:serverTimestamp()});}catch{remain.push(item);}}writeLocal({offlineQueue:remain});if(queueItems.length!==remain.length)say(`${queueItems.length-remain.length} queued message भेजे गए।`);}

  themeBtn.addEventListener('click',()=>{const current=readLocal().themeMode||'auto';const next=current==='auto'?'dark':current==='dark'?'light':'auto';writeLocal({themeMode:next});applyToolsTheme();});
  try{window.matchMedia?.('(prefers-color-scheme: dark)').addEventListener?.('change',applyToolsTheme);}catch{}
  applyToolsTheme();
  lockBtn.addEventListener('click',()=>{state.lockOpen=false;state.locked=!!readLocal().pinHash;if(state.locked)renderLock();else say('पहले Settings में PIN set करें।');});

  try{await flushOfflineQueue();}catch{/* opened panel shows actionable rules/network errors */}
}


const __pjmcStartTools = (ctx) => { if (!ctx || window.__PJMC_TOOLS_STARTED) return; window.__PJMC_TOOLS_STARTED = true; initPjmcTools(ctx).catch(e => { window.__PJMC_TOOLS_STARTED = false; console.warn('PJMC Chat module disabled; core chat remains available:', e); }); };
window.__PJMC_TOOLS_INIT = __pjmcStartTools;
window.addEventListener('pjmc-tools-context', (event) => __pjmcStartTools(event.detail), { once: true });
if (window.__PJMC_TOOLS_CONTEXT) __pjmcStartTools(window.__PJMC_TOOLS_CONTEXT);

</script>
<div id="dashboardContactDialog" hidden role="dialog" aria-modal="true" aria-labelledby="dashboardContactTitle" aria-describedby="dashboardContactText">
 <div class="dashboard-contact-card">
  <img id="dashboardContactPhoto" alt="">
  <h3 id="dashboardContactTitle"></h3><strong id="dashboardContactName"></strong>
  <p id="dashboardContactText"></p><div id="dashboardContactError" role="alert" hidden></div>
  <div class="dashboard-contact-actions"><button type="button" id="dashboardContactCancel">रद्द करें</button><button type="button" id="dashboardContactConfirm"></button></div>
 </div>
</div>
</body>
</html>
