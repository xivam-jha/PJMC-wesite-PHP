<?php
declare(strict_types=1);
define('PJ3',true);
require __DIR__.'/common.php';
require __DIR__.'/media.php';
require __DIR__.'/edit.php';
require __DIR__.'/manifest.php';
require __DIR__.'/publish.php';
$admin=admin3();
function screen3(): array {
    global $cfg;
    return tx3(static function($c)use($cfg){
        $circles=q3('SELECT * FROM pj3_circles WHERE deleted=0 ORDER BY pos')->fetchAll();
        $items=q3('SELECT i.*,COALESCE(x.views_total,0) AS views_total,COALESCE(x.likes_total,0) AS likes_total
          FROM pj3_items i JOIN pj3_circles c ON c.id=i.circle_id
          LEFT JOIN (SELECT status_id,cv,SUM(seen) views_total,SUM(liked) likes_total FROM pj3_state GROUP BY status_id,cv) x
          ON i.id=x.status_id AND i.cv=x.cv WHERE i.deleted=0 ORDER BY c.pos,i.pos')->fetchAll();
        foreach($circles as &$row)$row['names']=decode3($row['names']);
        unset($row);
        foreach($items as &$row)$row['labels']=decode3($row['labels']);
        unset($row);
        return ['control'=>$c,'circles'=>$circles,'items'=>$items,'server'=>time()*1000,
            'limit'=>min(PJMC_VIDEO_MAX_BYTES,$cfg['video_limit'])];
    });
}
if($_SERVER['REQUEST_METHOD']==='POST'){
    $saved=false;
    try{
        $a=field3('action');
        switch($a){
            case 'prepare':reply3(prepareVideo3());
            case 'preview':reply3(preview3());
            case 'cleanup':reply3(cleanup3());
            case 'mirror':reply3(mirror3()+screen3());
            case 'read':reply3(screen3());
            case 'retry':case 'resume':publish3($a==='retry');break;
            case 'global':case 'save':case 'delete':case 'hide':case 'show':case 'republish':case 'position':
                change3($a,$admin);$saved=true;publish3();break;
            default:reply3(['error'=>'अनजान अनुरोध।'],400);
        }
        reply3(screen3());
    }catch(DomainException $e){reply3(['error'=>$e->getMessage()],422);}
    catch(Throwable){reply3(['error'=>$saved?'बदलाव सहेजा गया। पुष्टि के लिए पेज फिर खोलें।':'अनुरोध पूरा नहीं हुआ। दोबारा भेजने से पहले स्थिति जाँचें।'],503);}
}
if($_SERVER['REQUEST_METHOD']!=='GET')reply3(['error'=>'method'],405);
?>
<!doctype html>
<html lang="hi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf" content="<?=htmlspecialchars($_SESSION['pj3_csrf'],ENT_QUOTES,'UTF-8')?>">
<title>स्टेटस प्रबंधन · PJMC</title>
<link rel="stylesheet" href="screen.css">
<script src="screen.js" defer></script>
</head>
<body>
<header><div class="wrap bar"><strong><b>PJ</b> PJMC <span> / व्यवस्थापन</span></strong><button id="global" disabled>फ़ीड…</button></div></header>
<main class="wrap">
<div class="bar intro"><div><h1>स्टेटस</h1><p id="summary">लोड हो रहा है…</p></div>
<div class="actions"><button id="addCircle" disabled>＋ सर्कल</button><button class="primary" id="addItem" disabled>＋ स्टेटस</button></div></div>
<div class="bar notice" id="notice" hidden><span id="message"></span><button id="retry">फिर कोशिश करें</button></div>
<section><div class="bar"><h2>सर्कल</h2><small>समय भारत के अनुसार</small></div><div id="circles"></div></section>
<section>
<div class="bar"><h2>सभी स्टेटस</h2><div class="actions"><input id="search" type="search" placeholder="खोजें…" aria-label="स्टेटस खोजें"><select id="filter" aria-label="सर्कल चुनें"></select></div></div>
<div id="items"></div>
<div class="bar foot"><small id="counts"></small><div class="actions"><button id="mirror">आँकड़े अपडेट करें</button><button id="cleanup">पुरानी फ़ाइलें साफ़ करें</button></div></div>
</section>
</main>
<dialog id="editor">
<div class="bar top"><h2 id="editTitle"></h2><button id="close" aria-label="बंद करें">✕</button></div>
<form id="form">
<input name="id" type="hidden"><input name="entity" type="hidden">
<div class="columns">
<div id="fields">
<div id="itemOptions" class="pair">
<label>सर्कल<select name="circle_id"></select></label>
<label>प्रकार<select name="kind"><option value="text">टेक्स्ट</option><option value="photo">फ़ोटो</option><option value="video">वीडियो</option></select></label>
</div>
<div class="pair">
<label>क्रम संख्या<input type="number" min="1" max="9999" name="pos" required></label>
<label id="duration">अवधि (सेकंड)<input type="number" name="seconds" value="8" min="3" max="120"></label>
</div>
<label id="fileLabel"><span id="fileText"></span><input type="file" name="file"></label>
<small id="limit"></small>
<div id="translations"></div>
<div id="timeFlags" class="actions"><label><input type="checkbox" name="show_date"> तारीख दिखाएँ</label><label><input type="checkbox" name="show_time"> समय दिखाएँ</label></div>
<h3>समय और अवधि</h3>
<div class="pair">
<label>शुरुआत<select name="start_mode"><option value="keep">मौजूदा समय</option><option value="now">अभी</option><option value="custom">समय चुनें</option></select></label>
<label>समाप्ति<select name="end_mode"><option value="keep">मौजूदा समय</option><option value="permanent">स्थायी</option><option value="day">24 घंटे बाद</option><option value="custom">समय चुनें</option></select></label>
<label id="startLabel">शुरू (IST)<input type="datetime-local" name="starts"></label>
<label id="endLabel">समाप्त (IST)<input type="datetime-local" name="ends"></label>
</div>
<small id="existingTime"></small>
</div>
<aside><div class="bar"><h3>प्रीव्यू</h3><select id="lang" aria-label="भाषा"><option value="hi">हिंदी</option><option value="en">English</option><option value="mai">मैथिली</option></select></div>
<div id="stage"><div id="art"></div><small id="pHeader"></small><h2 id="pTitle"></h2><div id="pBody"></div><p id="pCaption"></p><small id="pDate"></small></div>
<small id="context"></small>
</aside>
</div>
<div class="bar bottom"><button type="submit" id="draft" value="draft">ड्राफ्ट सहेजें</button><button type="submit" class="primary" id="save" value="publish">प्रकाशित करें</button></div>
</form>
</dialog>
<div id="toast" role="status" hidden></div>
<noscript>इस पेज के लिए JavaScript चालू करें।</noscript>
</body></html>
