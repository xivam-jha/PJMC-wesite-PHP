<?php
declare(strict_types=1);

/* PJMC Student Status: same-origin session API, MySQL source of truth.
 * All-student text/photo/video pilot only. No Firebase client writes.
 * GET: CSRF handshake. POST: state, view, reply, reaction.
 */
const PSI_ORIGIN = 'https://shivamonline.gt.tc';
const PSI_REACTIONS = ['❤️','👍','😂','😮','😢','🙏','🔥','👏'];
const PSI_LIMIT = 200;

final class PsiRequestError extends RuntimeException {
    public function __construct(public readonly int $httpStatus, string $message) {
        parent::__construct($message);
    }
}
function psiReject(int $code, string $message): never { throw new PsiRequestError($code,$message); }
function psiId(mixed $value): int {
    if (!is_int($value) && (!is_string($value) || !preg_match('/\A[1-9][0-9]*\z/D',$value))) psiReject(400,'Invalid identity.');
    $id = filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if ($id === false) psiReject(400,'Invalid identity.');
    return $id;
}
function psiValidate(array $body): array {
    $action = $body['action'] ?? null;
    $fields = match ($action) {
        'state' => [],
        'view' => ['status_id','content_version','position_ms','completed'],
        'reply' => ['status_id','content_version','request_id','message'],
        'reaction' => ['status_id','content_version','reaction'],
        default => psiReject(400,'Invalid action.')
    };
    $keys = array_merge(['action','csrf_token'],$fields);
    if (array_diff($keys,array_keys($body)) || array_diff(array_keys($body),$keys)) psiReject(400,'Invalid request fields.');
    if (!is_string($body['csrf_token'])) psiReject(400,'Invalid token.');
    if ($action === 'state') return $body;
    $body['status_id'] = psiId($body['status_id']);
    $body['content_version'] = psiId($body['content_version']);
    if ($action === 'view') {
        if (!is_int($body['position_ms']) || $body['position_ms'] < 0 || $body['position_ms'] > 120000 || !is_bool($body['completed'])) psiReject(400,'Invalid view progress.');
    } elseif ($action === 'reply') {
        $id = $body['request_id'];
        if (!is_string($id) || !preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/D',$id)) psiReject(400,'Invalid reply request ID.');
        $message = $body['message'];
        if (!is_string($message) || strlen($message) > 4000 || !preg_match('//u',$message) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$message)) psiReject(400,'Invalid reply.');
        $message = trim($message);
        if ($message === '' || !preg_match('/[^\p{Z}\p{C}\s]/u',$message) || preg_match_all('/./us',$message) > 1000) psiReject(400,'Reply must contain 1–1000 characters.');
        $body['message'] = $message;
    } else {
        if ($body['reaction'] !== null && !in_array($body['reaction'],PSI_REACTIONS,true)) psiReject(400,'Invalid reaction.');
    }
    return $body;
}
function psiReply(int $code,array $data): never {
    http_response_code($code);
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    echo json_encode($data,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    exit;
}
function psiQuery(PDO $db,string $sql,array $params): PDOStatement {
    $s=$db->prepare($sql); $s->execute($params); return $s;
}
function psiRate(string $key,int $limit): void {
    $now=time(); $events=$_SESSION[$key]??[];
    if (!is_array($events)) $events=[];
    $events=array_values(array_filter($events,static fn($t)=>is_int($t)&&$t>$now-60&&$t<=$now));
    if (count($events)>=$limit) { header('Retry-After: '.max(1,60-($now-min($events)))); psiReject(429,'Too many requests. Try again later.'); }
    $events[]=$now; $_SESSION[$key]=$events;
}
/* The same synchronized membership/config/group/item predicates as the manifest.
 * Mutations take row locks, including the current status and sync dependencies.
 */
function psiContext(PDO $db,int $student,bool $lock=false): array {
    $s=psiQuery($db,"SELECT s.id,c.is_enabled,m.member_id,cq.id AS config_queue
        FROM students s
        LEFT JOIN pjmc_status_membership_outbox m ON m.member_id=s.id AND m.revision>0 AND m.revision=m.applied_revision AND m.synced_at IS NOT NULL
        LEFT JOIN pjmc_status_config c ON c.id=1
        LEFT JOIN pjmc_status_sync_queue cq ON cq.entity_type='config' AND cq.entity_key='global' AND cq.operation='upsert'
            AND cq.revision=c.revision AND cq.applied_revision=c.revision AND cq.sync_state='synced' AND cq.locked_at IS NULL AND cq.lock_token IS NULL
        WHERE s.id=? AND BINARY s.status='Active' AND BINARY s.approval_status='Approved' AND TRIM(s.class)<>'' LIMIT 1".($lock?' FOR UPDATE':''),[$student]);
    $r=$s->fetch(PDO::FETCH_ASSOC); $s->closeCursor();
    if (!$r) psiReject(403,'Student access unavailable.');
    if ($r['is_enabled']===null) psiReject(503,'Status temporarily unavailable.');
    if ((int)$r['is_enabled']===1 && ($r['member_id']===null||$r['config_queue']===null)) psiReject(503,'Status temporarily unavailable.');
    return $r;
}
function psiVisibleSql(): string {
    return " FROM pjmc_status_items i
        JOIN pjmc_status_groups g ON g.id=i.group_id AND g.is_active=1 AND g.deleted_at IS NULL
        JOIN pjmc_status_sync_queue gq ON gq.entity_type='group' AND gq.entity_key=CAST(g.id AS CHAR)
            AND gq.revision=g.revision AND gq.applied_revision=g.revision AND gq.sync_state='synced' AND gq.operation='upsert' AND gq.locked_at IS NULL AND gq.lock_token IS NULL
        JOIN pjmc_status_sync_queue iq ON iq.entity_type='item' AND iq.entity_key=CAST(i.id AS CHAR)
            AND iq.revision=i.revision AND iq.applied_revision=i.revision AND iq.sync_state='synced' AND iq.operation='upsert' AND iq.locked_at IS NULL AND iq.lock_token IS NULL
        WHERE i.publish_state='published' AND i.deleted_at IS NULL AND i.status_type IN ('text','photo','video') AND i.audience_type='all'
        AND i.starts_at<=UTC_TIMESTAMP() AND ((i.is_permanent=1 AND i.expires_at IS NULL) OR (i.is_permanent=0 AND i.expires_at>UTC_TIMESTAMP() AND i.expires_at>i.starts_at))";
}
function psiItem(PDO $db,int $id,int $version): array {
    $s=psiQuery($db,'SELECT i.id,i.content_version,i.status_type,i.video_duration_ms,i.display_duration'.psiVisibleSql().' AND i.id=? AND i.content_version=? LIMIT 1 FOR UPDATE',[$id,$version]);
    $r=$s->fetch(PDO::FETCH_ASSOC); $s->closeCursor();
    if (!$r) psiReject(404,'Status unavailable.');
    return $r;
}
function psiState(PDO $db,int $student): array {
    // Restrict identities to the current visible list; never return another student's state.
    $s=psiQuery($db,'SELECT i.id,i.content_version'.psiVisibleSql().' ORDER BY g.is_pinned DESC,g.sort_order,g.id,i.is_pinned DESC,i.sort_order,i.id LIMIT '.(PSI_LIMIT+1),[]);
    $items=$s->fetchAll(PDO::FETCH_ASSOC); $s->closeCursor();
    if (count($items)>PSI_LIMIT) psiReject(503,'Status list temporarily unavailable.');
    if (!$items) return [];
    $ids=array_column($items,'id'); $in=implode(',',array_fill(0,count($ids),'?'));
    $s=psiQuery($db,"SELECT status_id,content_version,first_viewed_at,completed_at,resume_position_ms,is_completed FROM pjmc_status_views WHERE student_id=? AND status_id IN ($in)",array_merge([$student],$ids));
    $views=[]; while ($r=$s->fetch(PDO::FETCH_ASSOC)) $views[$r['status_id'].':'.$r['content_version']]=$r; $s->closeCursor();
    $s=psiQuery($db,"SELECT status_id,content_version,reaction,is_active,revision FROM pjmc_status_reactions WHERE student_id=? AND status_id IN ($in)",array_merge([$student],$ids));
    $reactions=[]; while ($r=$s->fetch(PDO::FETCH_ASSOC)) $reactions[$r['status_id'].':'.$r['content_version']]=$r; $s->closeCursor();
    $out=[];
    foreach ($items as $item) {
        $k=$item['id'].':'.$item['content_version']; $v=$views[$k]??null; $r=$reactions[$k]??null;
        $out[]=['status_id'=>(string)$item['id'],'content_version'=>(string)$item['content_version'],
            'seen'=>$v!==null && $v['first_viewed_at']!==null,'completed'=>$v!==null && (int)$v['is_completed']===1,
            'position_ms'=>(int)($v['resume_position_ms']??0),'reaction'=>$r!==null&&(int)$r['is_active']===1?$r['reaction']:null,
            'reaction_revision'=>(string)($r['revision']??0)];
    }
    return $out;
}
function psiView(PDO $db,int $student,array $item,array $body): array {
    $max=$item['status_type']==='video'?(int)$item['video_duration_ms']:($item['display_duration']===null?120000:(int)$item['display_duration']*1000);
    if ($max<1||$max>120000||$body['position_ms']>$max) psiReject(400,'Invalid view progress.');
    $position=$body['position_ms']; $complete=$body['completed']?1:0;
    // Repeated/offline requests cannot add fake duplicate views. Watch-time analytics deferred.
    $s=psiQuery($db,"INSERT INTO pjmc_status_views (status_id,student_id,content_version,first_viewed_at,last_viewed_at,completed_at,resume_position_ms,is_completed,view_count,total_watch_ms,updated_at)
        VALUES (?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP(),IF(?=1,UTC_TIMESTAMP(),NULL),?,?,1,0,UTC_TIMESTAMP())
        ON DUPLICATE KEY UPDATE first_viewed_at=COALESCE(first_viewed_at,VALUES(first_viewed_at)),last_viewed_at=UTC_TIMESTAMP(),
        completed_at=COALESCE(completed_at,VALUES(completed_at)),resume_position_ms=GREATEST(resume_position_ms,VALUES(resume_position_ms)),
        is_completed=GREATEST(is_completed,VALUES(is_completed)),view_count=GREATEST(view_count,1),updated_at=UTC_TIMESTAMP()",
        [$item['id'],$student,$item['content_version'],$complete,$position,$complete]); $s->closeCursor();
    $s=psiQuery($db,'SELECT resume_position_ms,is_completed FROM pjmc_status_views WHERE status_id=? AND student_id=? AND content_version=?',[$item['id'],$student,$item['content_version']]);
    $r=$s->fetch(PDO::FETCH_ASSOC); $s->closeCursor(); if (!$r) throw new RuntimeException('View not recorded.');
    return ['seen'=>true,'completed'=>(int)$r['is_completed']===1,'position_ms'=>(int)$r['resume_position_ms']];
}
function psiSendReply(PDO $db,int $student,array $item,array $body): array {
    // Unique(student_id,client_request_id): retries with the same UUID never duplicate a message.
    $s=psiQuery($db,"INSERT INTO pjmc_status_replies (client_request_id,status_id,student_id,content_version,message,is_admin_read,created_at)
        VALUES (?,?,?,?,?,0,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE id=id",[$body['request_id'],$item['id'],$student,$item['content_version'],$body['message']]); $s->closeCursor();
    $s=psiQuery($db,'SELECT id,status_id,content_version,message,deleted_at FROM pjmc_status_replies WHERE student_id=? AND client_request_id=? LIMIT 1 FOR UPDATE',[$student,$body['request_id']]);
    $r=$s->fetch(PDO::FETCH_ASSOC); $s->closeCursor();
    if (!$r || (string)$r['status_id']!==(string)$item['id'] || (string)$r['content_version']!==(string)$item['content_version'] || $r['message']!==$body['message'] || $r['deleted_at']!==null) psiReject(409,'Reply request already used.');
    return ['reply_id'=>(string)$r['id'],'request_id'=>$body['request_id']];
}
function psiReaction(PDO $db,int $student,array $item,array $body): array {
    $emoji=$body['reaction']; $active=$emoji===null?0:1;
    // Explicit set/remove (not toggle). Identical retry does not advance revision.
    $s=psiQuery($db,'SELECT id,reaction,is_active,revision FROM pjmc_status_reactions WHERE status_id=? AND student_id=? AND content_version=? LIMIT 1 FOR UPDATE',[$item['id'],$student,$item['content_version']]);
    $r=$s->fetch(PDO::FETCH_ASSOC); $s->closeCursor();
    if (!$r) {
        if (!$active) return ['reaction'=>null,'reaction_revision'=>'0'];
        $s=psiQuery($db,'INSERT INTO pjmc_status_reactions (status_id,student_id,content_version,reaction,is_active,revision,created_at,updated_at,removed_at) VALUES (?,?,?,?,1,1,UTC_TIMESTAMP(),UTC_TIMESTAMP(),NULL)',[$item['id'],$student,$item['content_version'],$emoji]); $s->closeCursor();
        return ['reaction'=>$emoji,'reaction_revision'=>'1'];
    }
    if ((int)$r['is_active']!==$active || $r['reaction']!==$emoji) {
        $s=psiQuery($db,'UPDATE pjmc_status_reactions SET reaction=?,is_active=?,revision=revision+1,updated_at=UTC_TIMESTAMP(),removed_at=IF(?=1,NULL,UTC_TIMESTAMP()) WHERE id=?',[$emoji,$active,$active,$r['id']]); $s->closeCursor();
        $s=psiQuery($db,'SELECT revision FROM pjmc_status_reactions WHERE id=?',[$r['id']]); $revision=$s->fetchColumn(); $s->closeCursor();
        if ($revision===false) throw new RuntimeException('Reaction not recorded.');
    } else $revision=$r['revision'];
    return ['reaction'=>$emoji,'reaction_revision'=>(string)$revision];
}
function psiMain(): never {
    ini_set('display_errors','0');
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, private, max-age=0'); header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff'); header('X-Frame-Options: DENY'); header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
    $conn=null;
    try {
        $method=$_SERVER['REQUEST_METHOD']??'';
        if (!in_array($method,['GET','POST'],true)) { header('Allow: GET, POST'); psiReject(405,'Method not allowed.'); }
        $origin=$_SERVER['HTTP_ORIGIN']??''; $site=$_SERVER['HTTP_SEC_FETCH_SITE']??'';
        if (($origin!==''&&$origin!==PSI_ORIGIN)||$site==='cross-site'||($method==='POST'&&$origin!==PSI_ORIGIN)) psiReject(403,'Invalid request origin.');
        if (session_status()===PHP_SESSION_NONE) { session_name('PJMC_STUDENT_SESSION'); if (!session_start()) throw new RuntimeException('Session unavailable.'); }
        if (session_name()!=='PJMC_STUDENT_SESSION') psiReject(401,'Student login required.');
        try { $student=psiId($_SESSION['student_id']??null); } catch (PsiRequestError $e) { psiReject(401,'Student login required.'); }
        psiRate('pjmc_status_interaction_requests',120);
        require dirname(__DIR__).'/config.php';
        if (!$conn instanceof PDO) throw new RuntimeException('Database unavailable.');
        $conn->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
        $context=psiContext($conn,$student);
        $now=time(); $token=$_SESSION['pjmc_status_interaction_csrf']??null;
        $valid=is_array($token)&&($token['student']??null)===$student&&is_string($token['value']??null)&&is_int($token['expires']??null)&&$token['expires']>$now;
        if ($method==='GET') {
            if (!$valid) { $token=['student'=>$student,'value'=>bin2hex(random_bytes(32)),'expires'=>$now+900]; $_SESSION['pjmc_status_interaction_csrf']=$token; }
            psiReply(200,['success'=>true,'schema_version'=>1,'student_uid'=>'student_'.$student,'enabled'=>(int)$context['is_enabled']===1,'csrf_token'=>$token['value'],'csrf_expires_at'=>$token['expires'],'reactions'=>PSI_REACTIONS]);
        }
        if ((int)$context['is_enabled']!==1) psiReject(403,'Status unavailable.');
        if (strtolower(trim(explode(';',(string)($_SERVER['CONTENT_TYPE']??''))[0]))!=='application/json') psiReject(415,'JSON required.');
        $raw=file_get_contents('php://input',false,null,0,8193);
        if (!is_string($raw)||strlen($raw)>8192) psiReject(413,'Request too large.');
        try { $body=json_decode($raw,true,8,JSON_THROW_ON_ERROR); } catch (JsonException $e) { psiReject(400,'Invalid JSON.'); }
        if (!is_array($body)||array_is_list($body)) psiReject(400,'Invalid request.');
        if (!$valid||!is_string($body['csrf_token']??null)||!hash_equals($token['value'],$body['csrf_token'])) psiReject(403,'Invalid or expired request token.');
        $body=psiValidate($body); $action=$body['action'];
        if ($action==='reply') psiRate('pjmc_status_reply_requests',12);
        $conn->beginTransaction();
        $context=psiContext($conn,$student,true);
        if ((int)$context['is_enabled']!==1) psiReject(403,'Status unavailable.');
        if ($action==='state') {
            $result=['items'=>psiState($conn,$student)];
        } else {
            $item=psiItem($conn,$body['status_id'],$body['content_version']);
            $result=match($action) {'view'=>psiView($conn,$student,$item,$body),'reply'=>psiSendReply($conn,$student,$item,$body),'reaction'=>psiReaction($conn,$student,$item,$body)};
            $result+=['status_id'=>(string)$item['id'],'content_version'=>(string)$item['content_version']];
        }
        $conn->commit();
        psiReply(200,['success'=>true,'student_uid'=>'student_'.$student]+$result);
    } catch (PsiRequestError $e) {
        if ($conn instanceof PDO&&$conn->inTransaction()) $conn->rollBack();
        psiReply($e->httpStatus,['success'=>false,'message'=>$e->getMessage()]);
    } catch (Throwable $e) {
        if ($conn instanceof PDO&&$conn->inTransaction()) $conn->rollBack();
        error_log('PJMC Status: interaction request failed.');
        psiReply(503,['success'=>false,'message'=>'Service temporarily unavailable.']);
    }
}
// CLI inclusion is used only for local pure-function tests, never HTTP requests.
if (PHP_SAPI!=='cli'||realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__) psiMain();
