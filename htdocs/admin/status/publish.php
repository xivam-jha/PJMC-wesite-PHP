<?php
declare(strict_types=1);
defined('PJ3') || exit;
function b643(string $s): string {return rtrim(strtr(base64_encode($s),'+/','-_'),'=');}
function signal3(int $rev): void {
    global $cfg;
    $project=$cfg['fcm_project'];$email=$cfg['fcm_email'];
    if(!preg_match('/^[a-z0-9-]+$/D',$project)||!filter_var($email,FILTER_VALIDATE_EMAIL)||!$cfg['fcm_key'])
        throw new RuntimeException('FCM settings');
    $url='https://oauth2.googleapis.com/token';
    $jwt=b643('{"alg":"RS256","typ":"JWT"}').'.'.b643(encode3(['iss'=>$email,'aud'=>$url,'iat'=>time(),
        'exp'=>time()+3300,'scope'=>'https://www.googleapis.com/auth/firebase.messaging']));
    if(!openssl_sign($jwt,$sig,str_replace('\\n',"\n",$cfg['fcm_key']),OPENSSL_ALGO_SHA256))throw new RuntimeException();
    [$code,$raw]=remote3($url,'POST',['Content-Type: application/x-www-form-urlencoded'],
        http_build_query(['grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer','assertion'=>$jwt.'.'.b643($sig)]));
    if($code!==200||!($token=decode3($raw)['access_token']??null))throw new RuntimeException();
    $msg=['topic'=>'pjmc_status_v3_all',
        'android'=>['priority'=>'NORMAL','ttl'=>'3600s','collapse_key'=>'pjmc_status_v3'],
        'data'=>['type'=>'pjmc_status_invalidate','schema_version'=>'1','scope'=>'all','revision'=>(string)$rev,'feed'=>'global_v3']];
    [$code,$raw]=remote3("https://fcm.googleapis.com/v1/projects/$project/messages:send",'POST',
        ["Authorization: Bearer $token",'Content-Type: application/json'],encode3(['message'=>$msg]));
    if($code!==200||empty(decode3($raw)['name']))throw new RuntimeException();
}
function retryTime3(int $tries): string {
    return gmdate('Y-m-d H:i:s',time()+min(3600,30*(2**min(7,$tries)))+random_int(0,10));
}
function publish3(bool $force=false): void {
    tx3(static function($ctl)use($force){
        $rev=(int)$ctl['revision'];
        if($rev<=(int)$ctl['live_rev'])return;
        $p=q3('SELECT * FROM pj3_publications WHERE rev=?',[$rev])->fetch();
        if(!$p)throw new RuntimeException();
        if(!$force&&$p['retry_at']&&$p['retry_at']>gmdate('Y-m-d H:i:s'))return;
        try{
            if(!hash_equals($p['digest'],hash('sha256',$p['snapshot'])))throw new RuntimeException();
            $answer=rpc3('publish',['p_body'=>$p['snapshot'],'p_sha'=>$p['digest']]);
            $readback=rpc3('head');
            foreach([$answer,$readback] as $r)
                if(($r['revision']??'')!==(string)$rev||($r['sha256']??'')!==$p['digest'])throw new RuntimeException();
        }catch(Throwable){
            q3("UPDATE pj3_publications SET phase='failed',attempts=attempts+1,retry_at=? WHERE rev=?",
                [retryTime3((int)$p['attempts']),$rev]);return;
        }
        q3("UPDATE pj3_publications SET phase='superseded' WHERE phase='live'");
        q3("UPDATE pj3_publications SET phase='live',confirmed_at=UTC_TIMESTAMP(),attempts=attempts+1,retry_at=NULL WHERE rev=?",[$rev]);
        q3('UPDATE pj3_control SET live_rev=?,signal_tries=0,next_signal=NULL WHERE singleton=1',[$rev]);
        // Keep both confirmed snapshots, retain recent history; bound storage growth.
        q3("UPDATE pj3_publications SET snapshot='' WHERE phase='superseded' AND rev<? AND snapshot<>''
            AND (confirmed_at IS NULL OR rev<?) LIMIT 25",[max(0,$rev-20),(int)$ctl['live_rev']]);
    });
    tx3(static function($ctl)use($force){
        $rev=(int)$ctl['live_rev'];
        if(!$rev||$rev<=(int)$ctl['signalled']||$rev!==(int)$ctl['revision'])return;
        if(!$force&&$ctl['next_signal']&&$ctl['next_signal']>gmdate('Y-m-d H:i:s'))return;
        try{signal3($rev);}
        catch(Throwable){
            q3('UPDATE pj3_control SET signal_tries=signal_tries+1,next_signal=? WHERE singleton=1',
                [retryTime3((int)$ctl['signal_tries'])]);return;
        }
        q3('UPDATE pj3_control SET signalled=?,next_signal=NULL WHERE singleton=1',[$rev]);
    });
}
function mirror3(): array {
    // Never acknowledge a remote event until its local transaction has committed.
    $ack=[];$processed=0;
    for($round=0;$round<4;$round++){
        $batch=rpc3('events',['p_ack'=>$ack]);
        if(!is_array($batch))throw new RuntimeException();
        if(!$batch){
            q3('UPDATE pj3_control SET mirror_at=UTC_TIMESTAMP() WHERE singleton=1');
            return ['more'=>false,'processed'=>$processed];
        }
        if($round===3)break;
        $ack=tx3(static function()use($batch){
            $ids=[];
            foreach($batch as $event){
                $d=$event['data'];$eid=num3($event['id']);$ids[]=$eid;
                $p=[num3($d['student_id']),num3($d['status_id']),num3($d['cv'])];
                if(isset($d['request_id'])){
                    q3('INSERT INTO pj3_replies(student_id,status_id,cv,request_id,message,sent_at)
                        VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE request_id=request_id',
                        [...$p,$d['request_id'],$d['message'],gmdate('Y-m-d H:i:s',strtotime($d['sent_at']))]);
                }else{
                    q3('INSERT INTO pj3_state(student_id,status_id,cv,seen,completed,position_ms,liked,reaction,event_id)
                        VALUES(?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE
                        seen=IF(event_id<VALUES(event_id),VALUES(seen),seen),
                        completed=IF(event_id<VALUES(event_id),VALUES(completed),completed),
                        position_ms=IF(event_id<VALUES(event_id),VALUES(position_ms),position_ms),
                        liked=IF(event_id<VALUES(event_id),VALUES(liked),liked),
                        reaction=IF(event_id<VALUES(event_id),VALUES(reaction),reaction),
                        event_id=GREATEST(event_id,VALUES(event_id))',
                        [...$p,(int)$d['seen'],(int)$d['completed'],$d['position_ms'],(int)$d['liked'],$d['reaction'],$eid]);
                }
            }
            return $ids;
        });
        $processed+=count($batch);
    }
    return ['more'=>true,'processed'=>$processed];
}
