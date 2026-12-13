<?php
declare(strict_types=1);
defined('PJ3') || exit;
function local3(string $s): string {
    $dt=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$s,new DateTimeZone('Asia/Kolkata'));
    check3($dt&&$dt->format('Y-m-d\TH:i')===$s&&(int)$dt->format('Y')>=2000,'सही तारीख और समय चुनें।');
    return gmdate('Y-m-d H:i:s',$dt->getTimestamp());
}
function iso3(?string $s): ?string {return $s===null?null:str_replace(' ','T',$s).'Z';}
function timing3(?array $old): array {
    $now=gmdate('Y-m-d H:i:s');
    $start=match(field3('start_mode')){
        'keep'=>$old['starts']??$now,'now'=>$now,'custom'=>local3(field3('starts')),
        default=>throw new DomainException('शुरुआत चुनें।')};
    $end=match(field3('end_mode')){
        'keep'=>$old['ends']??null,'permanent'=>null,
        'day'=>gmdate('Y-m-d H:i:s',strtotime($start.' UTC')+86400),
        'custom'=>local3(field3('ends')),default=>throw new DomainException('समाप्ति चुनें।')};
    check3(!$end||$end>$start,'समाप्ति शुरुआत के बाद होनी चाहिए।');
    check3(!$end||$end>$now||($old&&$end===$old['ends']),'समाप्ति भविष्य की रखें।');
    return [$start,$end];
}
function labels3(string $key,int $max): array {
    $a=[];
    foreach(['hi','en','mai'] as $lang){
        $v=field3($key.'_'.$lang);
        check3(mb_strlen($v)<=$max,'लिखा हुआ टेक्स्ट बहुत लंबा है।');
        $a[$lang]=$v;
    }
    return $a;
}
function record3(bool $circle,int $id): array {
    $table=$circle?'pj3_circles':'pj3_items';
    $row=q3("SELECT * FROM $table WHERE id=? AND deleted=0",[$id])->fetch();
    check3((bool)$row,'रिकॉर्ड नहीं मिला।');
    return $row;
}
function order3(int $group,int $revision,int $target=0,int $at=0): void {
    $table=$group?'pj3_items':'pj3_circles';
    $scope='deleted=0'.($group?' AND circle_id=?':'');
    $p=$group?[$group]:[];
    $old=q3("SELECT id,pos FROM $table WHERE $scope ORDER BY pos,id",$p)->fetchAll(PDO::FETCH_KEY_PAIR);
    $ids=array_keys($old);
    if($target){
        check3(isset($old[$target]));
        $ids=array_values(array_diff($ids,[$target]));
        array_splice($ids,max(0,min(count($ids),$at-1)),0,[$target]);
    }
    // Evacuate positions before rewriting. Negative positions belong to tombstones.
    $cases=[];$params=[];$changed=[];
    foreach($ids as $k=>$id){
        if((int)$old[$id]===$k+1)continue;
        $cases[]='WHEN ? THEN ?';$params[]=$id;$params[]=$k+1;$changed[]=$id;
    }
    if($changed){
        $marks=implode(',',array_fill(0,count($changed),'?'));
        q3("UPDATE $table SET pos=pos+1000000 WHERE id IN ($marks)",$changed);
        q3("UPDATE $table SET pos=CASE id ".implode(' ',$cases)." ELSE pos END,rev=? WHERE id IN ($marks)",
            [...$params,$revision,...$changed]);
    }
    if($group)q3('UPDATE pj3_circles SET rev=? WHERE id=?',[$revision,$group]);
}
function touch3(?string ...$shas): void {
    foreach(array_unique($shas) as $sha)if($sha)q3('UPDATE pj3_media SET touched=UTC_TIMESTAMP() WHERE sha=?',[$sha]);
}
function saveCircle3(int $id,?array $old,int $rev,array $uploads): void {
    global $conn;
    $name=labels3('name',70);
    check3(implode('',$name)!=='','सर्कल का नाम लिखें।');
    [$s,$e]=timing3($old);
    $cover=$uploads['cover']??$old['cover']??null;
    $data=[encode3($name),$cover,$s,$e,$rev];
    if($old){
        touch3($old['cover']);
        q3('UPDATE pj3_circles SET names=?,cover=?,starts=?,ends=?,rev=? WHERE id=?',[...$data,$id]);
    }else{
        q3('INSERT INTO pj3_circles(names,cover,starts,ends,rev,pos) VALUES(?,?,?,?,?,0)',$data);
        $id=(int)$conn->lastInsertId();
    }
    order3(0,$rev,$id,num3(field3('pos'),1,9999));
}
function saveItem3(int $id,?array $old,int $rev,array $uploads): void {
    global $conn;
    $group=num3(field3('circle_id'));record3(true,$group);
    $kind=field3('kind');check3(in_array($kind,['text','photo','video'],true));
    $labels=[];
    foreach(['title'=>120,'header'=>150,'content'=>2000,'caption'=>500] as $k=>$max)$labels[$k]=labels3($k,$max);
    check3($kind!=='text'||implode('',$labels['content'])!=='','टेक्स्ट लिखें।');
    $data=encode3($labels);
    $same=$old&&$kind===$old['kind'];
    $media=$uploads['media']??($same?$old['media']:null);
    $thumb=$uploads['thumb']??($same?$old['thumb']:null);
    check3($kind==='text'||$media!==null,'फ़ाइल चुनें।');
    check3($kind!=='video'||($thumb!==null&&(!isset($uploads['media'])||isset($uploads['thumb']))),'वीडियो थंबनेल आवश्यक है।');
    $ms=$kind==='video'?num3(q3("SELECT duration_ms FROM pj3_media WHERE sha=? AND kind='video' AND verified=1",[$media])->fetchColumn(),1,60000)
        :num3(field3('seconds'),3,120)*1000;
    $cv=$old?(int)$old['cv']+(int)(!$same||$old['labels']!==$data||$old['media']!==$media):1;
    [$s,$e]=timing3($old);
    $draft=(int)(field3('save_as')==='draft');
    check3(in_array(field3('save_as'),['draft','publish'],true));
    check3($draft||!$e||$e>gmdate('Y-m-d H:i:s'),'नई समाप्ति चुनें।');
    $values=[$group,$rev,$cv,$kind,$data,$media,$thumb,$ms,(int)isset($_POST['show_date']),(int)isset($_POST['show_time']),$s,$e,$draft];
    $move=$old&&(int)$old['circle_id']!==$group;
    if($old){
        touch3($old['media'],$old['thumb']);
        q3('UPDATE pj3_items SET circle_id=?,rev=?,cv=?,kind=?,labels=?,media=?,thumb=?,duration_ms=?,show_date=?,show_time=?,starts=?,ends=?,draft=?'.($move?',pos=0':'').' WHERE id=?',[...$values,$id]);
        if($move)order3((int)$old['circle_id'],$rev);
    }else{
        q3('INSERT INTO pj3_items(circle_id,rev,cv,kind,labels,media,thumb,duration_ms,show_date,show_time,starts,ends,draft,pos)
            VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,0)',$values);
        $id=(int)$conn->lastInsertId();
    }
    order3($group,$rev,$id,num3(field3('pos'),1,9999));
}
function modify3(string $action,int $rev,array $uploads): void {
    if($action==='global'){
        q3('UPDATE pj3_control SET enabled=? WHERE singleton=1',[num3(field3('enabled'),0,1)]);return;
    }
    $circle=field3('entity')==='circle';
    check3($circle||field3('entity')==='item');
    $table=$circle?'pj3_circles':'pj3_items';
    $id=num3(field3('id','0'),0);
    $old=$id?record3($circle,$id):null;
    if($action==='save'){
        if($circle)saveCircle3($id,$old,$rev,$uploads);
        else saveItem3($id,$old,$rev,$uploads);
        return;
    }
    check3($id>0);
    $group=$circle?0:(int)$old['circle_id'];
    if($action==='position'){
        order3($group,$rev,$id,num3(field3('pos'),1,9999));return;
    }
    if($action==='delete'){
        if($circle){
            check3(!q3('SELECT 1 FROM pj3_items WHERE circle_id=? AND deleted=0 LIMIT 1',[$id])->fetchColumn(),
                'पहले इस सर्कल के स्टेटस दूसरे सर्कल में ले जाएँ या हटाएँ।');
            touch3($old['cover']);$clear='cover=NULL';
        }else{
            touch3($old['media'],$old['thumb']);$clear='media=NULL,thumb=NULL';
        }
        q3("UPDATE $table SET deleted=1,rev=?,pos=-CAST(id AS SIGNED),$clear WHERE id=?",[$rev,$id]);
        order3($group,$rev);return;
    }
    if($action==='republish'&&!$circle){
        check3(!$old['ends']||$old['ends']>gmdate('Y-m-d H:i:s'),'पहले समाप्ति बदलें।');
        q3('UPDATE pj3_items SET rev=?,draft=0,hidden=0 WHERE id=?',[$rev,$id]);
    }else{
        check3(in_array($action,['hide','show'],true));
        q3("UPDATE $table SET rev=?,hidden=? WHERE id=?",[$rev,(int)($action==='hide'),$id]);
    }
    if($group)q3('UPDATE pj3_circles SET rev=? WHERE id=?',[$rev,$group]);
}
