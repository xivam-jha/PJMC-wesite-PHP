<?php
/* =========================================================
   PJMC V6 FIREBASE PUSH BACKEND
   - Register/unregister web FCM tokens
   - Send direct/pair/admin/broadcast/announcement pushes
   - Uses existing PHP sessions + Firebase service-account JSON
   - Does NOT expose service-account/private key to browser
========================================================= */
error_reporting(E_ALL);
ini_set('display_errors','0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

auto_session:
if(session_status()===PHP_SESSION_NONE){
    if(!empty($_COOKIE['PJMC_STUDENT_SESSION'])) session_name('PJMC_STUDENT_SESSION');
    session_start();
}
require_once dirname(__DIR__).'/config.php';

function out_json(array $d,int $status=200): void { http_response_code($status); echo json_encode($d,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit; }
function body_json(): array { $raw=file_get_contents('php://input');$d=json_decode($raw?:'[]',true);return is_array($d)?$d:[]; }
function service_account(): array {
  $cands=[dirname(__DIR__).'/private/firebase-service-account.json',dirname(__DIR__).'/firebase-service-account.json',__DIR__.'/private/firebase-service-account.json',__DIR__.'/firebase-service-account.json'];
  foreach($cands as $p){ if(is_file($p)){ $d=json_decode((string)file_get_contents($p),true); if(is_array($d)&&!empty($d['client_email'])&&!empty($d['private_key'])) return $d; } }
  throw new Exception('Firebase service account file not found.');
}
function b64u($v){return rtrim(strtr(base64_encode($v),'+/','-_'),'=');}
function google_access_token(array $sa): string {
  $now=time();
  $header=b64u(json_encode(['alg'=>'RS256','typ'=>'JWT'],JSON_UNESCAPED_SLASHES));
  $payload=b64u(json_encode(['iss'=>$sa['client_email'],'scope'=>'https://www.googleapis.com/auth/firebase.messaging','aud'=>'https://oauth2.googleapis.com/token','iat'=>$now,'exp'=>$now+3600],JSON_UNESCAPED_SLASHES));
  $unsigned=$header.'.'.$payload;$sig='';
  if(!openssl_sign($unsigned,$sig,$sa['private_key'],OPENSSL_ALGO_SHA256)) throw new Exception('Unable to sign Google OAuth JWT.');
  $jwt=$unsigned.'.'.b64u($sig);
  $ch=curl_init('https://oauth2.googleapis.com/token');
  curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/x-www-form-urlencoded'],CURLOPT_POSTFIELDS=>http_build_query(['grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer','assertion'=>$jwt]),CURLOPT_TIMEOUT=>20]);
  $raw=curl_exec($ch);$err=curl_error($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
  if($raw===false||$code<200||$code>=300) throw new Exception('Google OAuth token failed'.($err?': '.$err:' (HTTP '.$code.')'));
  $d=json_decode($raw,true);if(!is_array($d)||empty($d['access_token']))throw new Exception('Google OAuth response invalid.');return $d['access_token'];
}
function ensure_tokens_table(PDO $conn): void {
  $conn->exec("CREATE TABLE IF NOT EXISTS pjmc_fcm_tokens (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, uid VARCHAR(120) NOT NULL, role VARCHAR(20) NOT NULL, token TEXT NOT NULL, token_hash CHAR(64) NOT NULL, device_id VARCHAR(160) DEFAULT '', user_agent VARCHAR(255) DEFAULT '', is_active TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE KEY uq_token_hash (token_hash), KEY idx_uid_active (uid,is_active)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function actor(): array {
  if(!empty($_SESSION['admin_id'])) return ['role'=>'admin','uid'=>'pjmc_admin_'.(string)$_SESSION['admin_id'],'studentId'=>null];
  if(!empty($_SESSION['student_id'])) return ['role'=>'student','uid'=>'student_'.(string)$_SESSION['student_id'],'studentId'=>(string)$_SESSION['student_id']];
  out_json(['success'=>false,'message'=>'Login required.'],401);
}
function firestore_get(array $sa,string $path): ?array {
  $tok=google_access_token($sa);
  $url='https://firestore.googleapis.com/v1/projects/pjmc-live-chat/databases/(default)/documents/'.ltrim($path,'/');
  $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$tok],CURLOPT_TIMEOUT=>20]);$raw=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);if($raw===false||$code===404)return null;if($code<200||$code>=300)throw new Exception('Firestore lookup failed (HTTP '.$code.').');$d=json_decode($raw,true);return is_array($d)?$d:null;
}
function firestore_string($doc,string $field): string { return (string)($doc['fields'][$field]['stringValue'] ?? ''); }
function approved_pair_for(array $sa,string $a,string $b): bool {
  [$x,$y]=array_values([$a,$b]);$parts=[$x,$y];sort($parts,SORT_STRING);$cid=$parts[0].'__'.$parts[1];$d=firestore_get($sa,'approvals/'.rawurlencode($cid));if(!$d)return false;return firestore_string($d,'status')==='approved' && in_array($a,[firestore_string($d,'studentA'),firestore_string($d,'studentB')],true) && in_array($b,[firestore_string($d,'studentA'),firestore_string($d,'studentB')],true);
}
function fcm_send_one(string $accessToken,string $project,string $token,array $data): array {
  $data=array_map(static fn($v)=>(string)$v,$data);
  $payload=['message'=>['token'=>$token,'data'=>$data,'webpush'=>['headers'=>['Urgency'=>'high']]]];
  $ch=curl_init('https://fcm.googleapis.com/v1/projects/'.rawurlencode($project).'/messages:send');
  curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$accessToken,'Content-Type: application/json; charset=utf-8'],CURLOPT_POSTFIELDS=>json_encode($payload,JSON_UNESCAPED_SLASHES),CURLOPT_TIMEOUT=>20]);
  $raw=curl_exec($ch);$err=curl_error($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);return ['ok'=>$code>=200&&$code<300,'code'=>$code,'raw'=>$raw,'error'=>$err];
}

$action=(string)($_GET['action']??'');$actor=actor();ensure_tokens_table($conn);$input=body_json();

if($action==='register'){
  $token=trim((string)($input['token']??''));if($token==='')out_json(['success'=>false,'message'=>'FCM token missing.'],400);
  $hash=hash('sha256',$token);$device=mb_substr((string)($input['deviceId']??''),0,160);$ua=mb_substr((string)($input['userAgent']??''),0,255);$now=date('Y-m-d H:i:s');
  $st=$conn->prepare("INSERT INTO pjmc_fcm_tokens (uid,role,token,token_hash,device_id,user_agent,is_active,created_at,updated_at) VALUES (?,?,?,?,?,?,1,?,?) ON DUPLICATE KEY UPDATE uid=VALUES(uid),role=VALUES(role),device_id=VALUES(device_id),user_agent=VALUES(user_agent),is_active=1,updated_at=VALUES(updated_at)");
  $st->execute([$actor['uid'],$actor['role'],$token,$hash,$device,$ua,$now,$now]);out_json(['success'=>true,'registered'=>true]);
}
if($action==='unregister'){
  $token=trim((string)($input['token']??''));if($token!==''){$st=$conn->prepare('UPDATE pjmc_fcm_tokens SET is_active=0,updated_at=? WHERE token_hash=?');$st->execute([date('Y-m-d H:i:s'),hash('sha256',$token)]);}out_json(['success'=>true]);
}

$sa=service_account();
if($action==='send'){
  $targets=$input['targets']??[];if(!is_array($targets))$targets=[$targets];$targets=array_values(array_unique(array_filter(array_map('strval',$targets))));if(!$targets)out_json(['success'=>false,'message'=>'No targets.'],400);
  $title=trim((string)($input['title']??'PJMC Messages'));$body=trim((string)($input['body']??''));$cid=trim((string)($input['cid']??''));$type=trim((string)($input['type']??'message'));$url=trim((string)($input['url']??'/firebase/firebase_msg.php'));$messageId=trim((string)($input['messageId']??''));
  if($actor['role']==='student'){
    foreach($targets as $t){
      if($t==='__ADMIN__')continue;
      if(!str_starts_with($t,'student_')||$t===$actor['uid'])out_json(['success'=>false,'message'=>'Invalid student notification target.'],403);
      if(!approved_pair_for($sa,$actor['uid'],$t))out_json(['success'=>false,'message'=>'Student chat is not approved.'],403);
    }
  }
  $expanded=[];foreach($targets as $t){if($t==='__ADMIN__'){$q=$conn->query("SELECT uid FROM pjmc_fcm_tokens WHERE role='admin' AND is_active=1");foreach($q->fetchAll(PDO::FETCH_COLUMN) as $u)$expanded[]=(string)$u;}elseif($t==='__STUDENTS__'){$q=$conn->query("SELECT DISTINCT uid FROM pjmc_fcm_tokens WHERE role='student' AND is_active=1");foreach($q->fetchAll(PDO::FETCH_COLUMN) as $u)$expanded[]=(string)$u;}else{$expanded[]=$t;}}
  $expanded=array_values(array_unique($expanded));if(count($expanded)>1000) $expanded=array_slice($expanded,0,1000);
  if(!$expanded)out_json(['success'=>true,'sent'=>0,'failed'=>0,'message'=>'No registered devices.']);
  $placeholders=implode(',',array_fill(0,count($expanded),'?'));$st=$conn->prepare("SELECT uid,token,token_hash FROM pjmc_fcm_tokens WHERE is_active=1 AND uid IN ($placeholders)");$st->execute($expanded);$rows=$st->fetchAll(PDO::FETCH_ASSOC);
  $access=google_access_token($sa);$sent=0;$failed=0;$invalid=[];
  foreach($rows as $row){$res=fcm_send_one($access,'pjmc-live-chat',$row['token'],['title'=>$title,'body'=>$body,'cid'=>$cid,'type'=>$type,'url'=>$url,'messageId'=>$messageId,'sentAt'=>(string)time()]);if($res['ok'])$sent++;else{$failed++;if(stripos((string)$res['raw'],'UNREGISTERED')!==false||stripos((string)$res['raw'],'registration-token-not-registered')!==false)$invalid[]=$row['token_hash'];}}
  if($invalid){$place=implode(',',array_fill(0,count($invalid),'?'));$st=$conn->prepare("UPDATE pjmc_fcm_tokens SET is_active=0,updated_at=? WHERE token_hash IN ($place)");$st->execute(array_merge([date('Y-m-d H:i:s')],$invalid));}
  out_json(['success'=>true,'sent'=>$sent,'failed'=>$failed,'devices'=>count($rows)]);
}

out_json(['success'=>false,'message'=>'Unknown action.'],400);
