<?php
declare(strict_types=1);
defined('PJ3') || exit;
function asset3(?string $sha,array $pool,string $kind): ?array {
    if(!$sha)return null;
    $m=$pool[hash3($sha)]??null;
    $video=$kind==='video';
    $max=match($kind){'cover'=>200000,'thumb'=>102400,'photo'=>307200,'video'=>20971520};
    check3($m&&$m['verified']&&($m['kind']==='video')===$video&&$m['bytes']>0&&$m['bytes']<=$max,
        'मीडिया की पुष्टि बाकी है।');
    return ['ref'=>key3($sha,$video),'version'=>substr($sha,0,32),'sha256'=>$sha,
        'bytes'=>(int)$m['bytes'],'mime'=>$video?'video/mp4':'image/jpeg'];
}
function manifest3(int $rev,bool $enabled,array $circles,array $items,array $media): array {
    check3(count($circles)<=200&&count($items)<=200,'अधिकतम 200 सर्कल और कुल 200 स्टेटस रखें।');
    $pool=array_column($media,null,'sha');
    $map=[];$positions=[];
    $doc=['schema_version'=>3,'global_revision'=>(string)$rev,'server_time'=>gmdate('Y-m-d\TH:i:s\Z'),
        'enabled'=>$enabled,'complete'=>true,'removal_mode'=>'authoritative_snapshot','circles'=>[]];
    foreach($circles as $idx=>$c){
        $id=$c['id'];$positions[$id]=0;
        check3((int)$c['pos']===$idx+1&&(!$c['ends']||$c['ends']>$c['starts']));
        $cover=asset3($c['cover'],$pool,'cover');
        if(!$enabled||$c['hidden']||($c['ends']&&$c['ends']<=gmdate('Y-m-d H:i:s')))continue;
        $map[$id]=['circle_id'=>(string)$id,'revision'=>(string)$c['rev'],'name'=>decode3($c['names']),
            'position'=>(int)$c['pos'],'cover'=>$cover,'cover_version'=>$cover['version']??null,
            'starts_at'=>iso3($c['starts']),'expires_at'=>iso3($c['ends']),'items'=>[]];
    }
    foreach($items as $i){
        $gid=$i['circle_id'];$type=$i['kind'];
        check3(isset($positions[$gid])&&++$positions[$gid]===(int)$i['pos']&&(!$i['ends']||$i['ends']>$i['starts']));
        check3(($type==='text')===($i['media']===null)&&($type==='video')===($i['thumb']!==null));
        $asset=asset3($i['media'],$pool,$type);
        $thumb=asset3($i['thumb'],$pool,'thumb');
        $ms=(int)$i['duration_ms'];
        check3($type==='video'?($ms>0&&$ms<=60000&&$ms===(int)$pool[$i['media']]['duration_ms']):($ms>=3000&&$ms<=120000));
        if(!isset($map[$gid])||$i['hidden']||$i['draft']||($i['ends']&&$i['ends']<=gmdate('Y-m-d H:i:s')))continue;
        $map[$gid]['items'][]=['status_id'=>(string)$i['id'],'revision'=>(string)$i['rev'],
            'content_version'=>(string)$i['cv'],'media_version'=>$asset['version']??null,
            'type'=>$type,'position'=>(int)$i['pos'],'duration_ms'=>$ms,
            'show_date'=>(bool)$i['show_date'],'show_time'=>(bool)$i['show_time'],
            'starts_at'=>iso3($i['starts']),'expires_at'=>iso3($i['ends']),
            'media'=>$asset,'thumbnail'=>$thumb]+decode3($i['labels']);
    }
    $doc['circles']=array_values($map);
    return $doc;
}
function change3(string $action,int $admin): int {
    $base=num3(field3('base'),0);$uploads=[];
    if($action==='save'){
        if(field3('entity')==='circle')$uploads['cover']=ingest3('cover','cover');
        elseif(field3('kind')==='photo')$uploads['media']=ingest3('file','photo');
        elseif(field3('kind')==='video'&&field3('video_sha')!==''){
            $uploads['media']=hash3(field3('video_sha'));
            verify3($uploads['media']); $uploads['thumb']=ingest3('thumbnail','thumb');
        }
    }
    return tx3(static function($control)use($action,$base,$admin,$uploads){
        check3((int)$control['revision']===$base,'दूसरे बदलाव आ गए हैं। पेज दोबारा खोलें।');
        $rev=$base+1;
        modify3($action,$rev,$uploads);
        $enabled=(bool)q3('SELECT enabled FROM pj3_control WHERE singleton=1')->fetchColumn();
        $doc=manifest3($rev,$enabled,
            q3('SELECT * FROM pj3_circles WHERE deleted=0 ORDER BY pos')->fetchAll(),
            q3('SELECT * FROM pj3_items WHERE deleted=0 ORDER BY circle_id,pos')->fetchAll(),
            q3('SELECT * FROM pj3_media WHERE verified=1')->fetchAll());
        $body=encode3($doc);
        check3(strlen($body)<=524288,'फ़ीड 512 KiB से बड़ी है। कुछ सामग्री हटाएँ।');
        q3("UPDATE pj3_publications SET phase='superseded' WHERE phase IN ('pending','failed')");
        q3("INSERT INTO pj3_publications(rev,admin_id,snapshot,digest,phase,created_at) VALUES(?,?,?,?,'pending',UTC_TIMESTAMP())",
            [$rev,$admin,$body,hash('sha256',$body)]);
        q3('UPDATE pj3_control SET revision=? WHERE singleton=1',[$rev]);
        return $rev;
    });
}
