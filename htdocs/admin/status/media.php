<?php
declare(strict_types=1);
defined('PJ3') || exit;
require_once __DIR__.'/mp4.php';
function hash3(string $sha): string {
    check3((bool)preg_match('/^[a-f0-9]{64}$/D',$sha),'फ़ाइल का hash अमान्य है।');
    return $sha;
}
function key3(string $sha,bool $video): string {
    return 'pjmc-v3/'.hash3($sha).($video?'.mp4':'.jpg');
}
function sign3(string $key,bool $put=false): string {
    global $cfg;
    $path=($put?'/object/upload/sign/':'/object/sign/').$key;
    [$code,$raw]=sb3('/storage/v1'.$path,'POST',$put?'{}':'{"expiresIn":180}');
    if(!in_array($code,[200,201],true)) throw new RuntimeException('sign');
    $url=decode3($raw)[$put?'url':'signedURL']??'';
    if(str_starts_with($url,'/object/'))$url='/storage/v1'.$url;
    if(str_starts_with($url,'/storage/v1/'))$url=$cfg['supabase'].$url;
    $base=$cfg['supabase'].'/storage/v1'.$path.'?token=';
    if(!str_starts_with($url,$base)||!preg_match('/^[A-Za-z0-9._-]+$/D',substr($url,strlen($base))))
        throw new RuntimeException('invalid URL');
    return $url;
}
function ingest3(string $field,string $kind): ?string {
    $f=$_FILES[$field]??null;
    if(!$f||$f['error']===UPLOAD_ERR_NO_FILE)return null;
    check3($f['error']===UPLOAD_ERR_OK&&is_uploaded_file($f['tmp_name'])&&$f['size']>0&&
        $f['size']<=($kind==='thumb'?524288:5242880),'फ़ोटो अपलोड सीमा जाँचें।');
    $path=$f['tmp_name']; $info=@getimagesize($path);
    check3($info&&$info[0]>0&&$info[1]>0&&$info[0]*$info[1]<=8000000&&max($info[0],$info[1])<=8192
        &&in_array($info['mime'],['image/jpeg','image/png','image/webp'],true)
        &&(new finfo(FILEINFO_MIME_TYPE))->file($path)===$info['mime'],'JPEG, PNG या WebP, अधिकतम 8 MP चुनें।');
    $src=@imagecreatefromstring(file_get_contents($path));
    check3((bool)$src,'चित्र पढ़ा नहीं गया।');
    if($info['mime']==='image/jpeg'&&function_exists('exif_read_data')){
        $o=(int)(@exif_read_data($path)['Orientation']??1);
        if(in_array($o,[2,4,5,7],true))imageflip($src,IMG_FLIP_HORIZONTAL);
        $angle=match($o){3,4=>180,5,8=>90,6,7=>-90,default=>0};
        if($angle)$src=imagerotate($src,$angle,0);
    }
    [$edge,$max]=match($kind){'cover'=>[512,200000],'thumb'=>[640,102400],default=>[1280,307200]};
    $w=imagesx($src); $h=imagesy($src);
    $sw=$kind==='cover'?min($w,$h):$w; $sh=$kind==='cover'?$sw:$h;
    do{
        $scale=min(1,$edge/max($sw,$sh));
        $nw=max(1,(int)($sw*$scale)); $nh=max(1,(int)($sh*$scale));
        $out=imagecreatetruecolor($nw,$nh);
        imagefill($out,0,0,0xffffff);
        imagecopyresampled($out,$src,0,0,intdiv($w-$sw,2),intdiv($h-$sh,2),$nw,$nh,$sw,$sh);
        foreach([86,75,62,50] as $q){
            ob_start(); $ok=imagejpeg($out,null,$q); $bytes=ob_get_clean();
            if($ok&&strlen($bytes)>0&&strlen($bytes)<=$max)break 2;
        }
        $edge=(int)($edge*0.8);
    }while($edge>=240);
    check3($ok&&strlen($bytes)>0&&strlen($bytes)<=$max,'चित्र छोटा करके भेजें।');
    $sha=hash('sha256',$bytes);
    reserve3($sha,$kind,strlen($bytes));
    verify3($sha,$bytes);
    return $sha;
}
function reserve3(string $sha,string $kind,int $size): bool {
    return tx3(static function()use($sha,$kind,$size){
        q3('INSERT INTO pj3_media(sha,kind,bytes,touched) VALUES(?,?,?,UTC_TIMESTAMP())
            ON DUPLICATE KEY UPDATE touched=UTC_TIMESTAMP()',[$sha,$kind,$size]);
        $row=q3('SELECT * FROM pj3_media WHERE sha=?',[$sha])->fetch();
        check3(($row['kind']==='video')===($kind==='video')&&(int)$row['bytes']===$size);
        return (bool)$row['verified'];
    });
}
function prepareVideo3(): array {
    global $cfg;
    $sha=hash3(field3('sha'));
    $size=num3(field3('bytes'),1,min(PJMC_VIDEO_MAX_BYTES,$cfg['video_limit']));
    if(reserve3($sha,'video',$size)) return ['upload'=>null];
    return ['upload'=>sign3(key3($sha,true),true)];
}
function verify3(string $sha,?string $image=null): array {
    $m=q3('SELECT * FROM pj3_media WHERE sha=?',[hash3($sha)])->fetch();
    $video=$image===null;
    check3($m&&($m['kind']==='video')===$video,'कृपया फ़ाइल फिर चुनें।');
    if($m['verified'])return $m;
    $path='/storage/v1/object/'.key3($sha,$video);
    if(!$video){
        [$code]=sb3($path,'POST',$image,'image/jpeg');
        if(!in_array($code,[200,201,400,409],true))throw new RuntimeException('upload');
    }
    [$code,$raw]=sb3($path,'GET',null,'application/json',(int)$m['bytes']);
    check3($code===200&&strlen($raw)===(int)$m['bytes']&&hash_equals($sha,hash('sha256',$raw)),
        'अपलोड की पुष्टि नहीं हुई। फ़ाइल जाँचें और फिर भेजें।');
    $ms=null;
    if($video){
        try{$meta=pvvParse(static fn($offset,$length)=>substr($raw,$offset,$length),strlen($raw));}
        catch(DomainException){throw new DomainException('60 सेकंड तक का H.264 MP4 चुनें।');}
        $ms=$meta['duration_ms'];
    }
    q3('UPDATE pj3_media SET verified=1,duration_ms=?,touched=UTC_TIMESTAMP() WHERE sha=?',[$ms,$sha]);
    $m['duration_ms']=$ms;
    return $m;
}
function preview3(): array {
    $sha=hash3(field3('sha'));
    $m=q3('SELECT kind FROM pj3_media WHERE verified=1 AND sha=?',[$sha])->fetch();
    check3((bool)$m);
    return ['url'=>sign3(key3($sha,$m['kind']==='video'))];
}
function cleanup3(): array {
    return tx3(static function($c){
        check3($c['revision']===$c['live_rev'],'पहले लंबित प्रकाशन पूरा करें।');
        $head=rpc3('head');
        check3(($head['revision']??'')===(string)$c['live_rev'],'प्रकाशन की पुष्टि नहीं हुई।');
        $rows=q3("SELECT m.* FROM pj3_media m WHERE touched<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 7 DAY)
            AND NOT EXISTS(SELECT 1 FROM pj3_circles WHERE cover=m.sha)
            AND NOT EXISTS(SELECT 1 FROM pj3_items WHERE media=m.sha OR thumb=m.sha)
            ORDER BY touched LIMIT 5")->fetchAll();
        $keep=q3("SELECT snapshot FROM pj3_publications WHERE confirmed_at IS NOT NULL ORDER BY rev DESC LIMIT 2")->fetchAll(PDO::FETCH_COLUMN);
        $n=0;$failed=0;
        foreach($rows as $m){
            $sha=$m['sha'];
            if(str_contains(implode('',$keep),$sha))continue;
            try{
                [$code,$raw]=sb3('/storage/v1/object/'.key3($sha,$m['kind']==='video'),'DELETE');
                $missing=$code===404&&in_array(decode3($raw)['error']??'',['not_found','NoSuchKey'],true);
                if(!in_array($code,[200,204],true)&&!$missing)throw new RuntimeException();
                q3('DELETE FROM pj3_media WHERE sha=?',[$sha]); $n++; $outcome='removed';
            }catch(Throwable){$failed++;$outcome='retry';}
            q3('INSERT INTO pj3_cleanup(sha,outcome,attempted_at) VALUES(?,?,UTC_TIMESTAMP())',[$sha,$outcome]);
        }
        return ['removed'=>$n,'failed'=>$failed];
    });
}
