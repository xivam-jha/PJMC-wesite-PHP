<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}
require_once __DIR__ . '/../config.php';
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
header('Cache-Control: no-store');

function pjNoticeEscape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function pjNoticeYoutube($input) {
    if ($input === '') return '';
    $url = parse_url($input);
    $host = strtolower($url['host'] ?? '');
    $path = $url['path'] ?? '';
    $id = '';
    if (($url['scheme'] ?? '') === 'https') {
        if ($host === 'youtu.be') {
            $id = trim($path, '/');
        } elseif (in_array($host, ['youtube.com','www.youtube.com','m.youtube.com'], true)) {
            if ($path === '/watch') {
                parse_str($url['query'] ?? '', $query);
                $id = $query['v'] ?? '';
            } elseif (preg_match('~^/(?:shorts|embed|live)/([\w-]{11})/?$~D', $path, $match)) {
                $id = $match[1];
            }
        }
    }
    if (!is_string($id) || !preg_match('/^[A-Za-z0-9_-]{11}$/D', $id)) {
        throw new DomainException('पूरा YouTube वीडियो लिंक दें।');
    }
    return 'https://www.youtube.com/watch?v=' . $id;
}
function pjNoticeFileType($tmp) {
    $image = @getimagesize($tmp);
    $extensions = ['image/jpeg'=>'jpg', 'image/png'=>'png', 'image/webp'=>'webp'];
    if ($image && isset($extensions[$image['mime']])) {
        return ['photo', $extensions[$image['mime']]];
    }
    $head = file_get_contents($tmp, false, null, 0, 256);
    if (is_string($head) && strlen($head) >= 16 && substr($head, 4, 4) === 'ftyp') {
        $box = unpack('Nsize', substr($head, 0, 4));
        $length = min(strlen($head), $box['size']);
        $brands = array_merge([substr($head, 8, 4)], str_split(substr($head, 16, max(0,$length-16)), 4));
        if ($length >= 16 && array_intersect($brands, ['isom','iso2','iso4','iso5','iso6','mp41','mp42','avc1','M4V '])) {
            return ['video', 'mp4'];
        }
    }
    throw new DomainException('JPG, PNG, WebP फोटो या MP4 वीडियो चुनें।');
}

function pjNoticeRows($db, $lock = false) {
    $sql = 'SELECT id,title_hi,body_hi,title_en,body_en,title_mai,body_mai,status,
                   display_order,published_at,expires_at
            FROM dashboard_notices ORDER BY display_order,id';
    return $db->query($sql . ($lock ? ' FOR UPDATE' : ''))->fetchAll(PDO::FETCH_ASSOC);
}
function pjNoticeVersion($rows) {
    return hash('sha256', serialize($rows));
}
function noticeText($row, $field) {
    foreach (['hi','en','mai'] as $language) {
        $value = (string)($row[$field.'_'.$language] ?? '');
        if (trim($value) !== '') return $value;
    }
    return '';
}
function noticeValues($input, $old = []) {
    if (!is_string($input['title'] ?? null) || !is_string($input['body'] ?? null)) {
        throw new DomainException('फ़ॉर्म रीफ़्रेश करें और फिर सेव करें।');
    }
    $title = trim($input['title']);
    $body = trim(str_replace(["\r\n","\r"], "\n", $input['body']));
    if (!preg_match('/^.{0,255}$/usD', $title) || strlen($body) > 65535) {
        throw new DomainException('शीर्षक 255 अक्षरों तक रखें या संदेश छोटा करें।');
    }
    $values = [];
    foreach (['hi','en','mai'] as $language) {
        foreach (['title'=>$title,'body'=>$body] as $field=>$text) {
            $previous = trim(str_replace(["\r\n","\r"], "\n", noticeText($old, $field)));
            $unchanged = $old && $text === $previous;
            $values[] = $unchanged ? $old[$field.'_'.$language] : ($language === 'hi' ? $text : '');
        }
    }
    return $values;
}
function pjSaveNoticeSet($db) {
    $items = json_decode((string)($_POST['notice_set'] ?? ''), true);
    if (!is_array($items)) throw new DomainException('नोटिस सूची फिर से खोलें।');
    $db->beginTransaction();
    $rows = pjNoticeRows($db, true);
    if (!hash_equals(pjNoticeVersion($rows), (string)($_POST['version'] ?? ''))) {
        throw new DomainException('सूची बदल गई है। पेज रीफ़्रेश करके फिर सेव करें।');
    }
    $previous = array_column($rows, null, 'id');
    if (count($items) !== count($previous)) throw new DomainException('अधूरी सूची मिली।');
    $save = $db->prepare('UPDATE dashboard_notices SET title_hi=?,body_hi=?,title_en=?,body_en=?,
        title_mai=?,body_mai=?,status=?,display_order=?,published_at=?,expires_at=? WHERE id=?');
    $countMedia = $db->prepare('SELECT COUNT(*) FROM dashboard_notice_media WHERE notice_id=?');
    $tz = new DateTimeZone('Asia/Kolkata');
    $now = (new DateTimeImmutable('now', $tz))->format('Y-m-d H:i:s');
    foreach (array_values($items) as $index => $item) {
        $id = (int)($item['id'] ?? 0);
        $old = $previous[$id] ?? null;
        $status = $item['status'] ?? '';
        if (!$old || !in_array($status, ['draft','published','hidden'], true)) {
            throw new DomainException('नोटिस का चयन जाँचें।');
        }
        unset($previous[$id]);
        $values = noticeValues($item, $old);
        if (!array_filter($values, static function ($v) { return $v !== null && $v !== ''; })) {
            $countMedia->execute([$id]);
            if (!(int)$countMedia->fetchColumn()) throw new DomainException('#'.$id.' में टेक्स्ट या मीडिया चाहिए।');
        }
        $expiry = null;
        if (($item['expires'] ?? '') !== '') {
            $d = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $item['expires'], $tz);
            if (!$d || $d->format('Y-m-d\TH:i') !== $item['expires']) throw new DomainException('समाप्ति समय जाँचें।');
            $expiry = $d->format('Y-m-d H:i:s');
        }
        if ($status === 'published' && $old['status'] !== 'published' && $expiry !== null && $expiry <= $now) {
            throw new DomainException('#'.$id.' की समाप्ति बीत चुकी है। नई तारीख चुनें या खाली छोड़ें।');
        }
        $published = $old['published_at'];
        if ($status === 'published' && ($old['status'] !== 'published' || !$published)) $published = $now;
        array_push($values, $status, $index, $published, $expiry, $id);
        $save->execute($values);
    }
    $db->commit();
}

function pjMediaList($db, $id, $lock = false) {
    $stmt = $db->prepare('SELECT id,media_type,media_path,poster_path,display_order
        FROM dashboard_notice_media WHERE notice_id=? ORDER BY display_order,id'.($lock ? ' FOR UPDATE' : ''));
    $stmt->execute([$id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
function pjLocalMedia($path) {
    return is_string($path) && preg_match('~^uploads/dashboard_notices/[a-f0-9]{32}\.(jpg|png|webp|mp4)$~D', $path);
}
function pjMediaPacket($rows) {
    $items = [];
    foreach ($rows as $row) {
        $src = '';
        if (pjLocalMedia($row['media_path'])) $src = '../'.$row['media_path'];
        elseif ($row['media_type'] === 'youtube') {
            try { $src = pjNoticeYoutube($row['media_path']); } catch (DomainException $e) {}
        }
        $items[] = ['id'=>(int)$row['id'], 'type'=>$row['media_type'], 'src'=>$src];
    }
    return ['version'=>pjNoticeVersion($rows), 'items'=>$items];
}
function pjSaveMedia($db, $id, $dir, &$written) {
    $items = json_decode((string)($_POST['items'] ?? ''), true);
    if (!is_array($items) || !isset($_POST['items_count']) || count($items) !== (int)$_POST['items_count']) {
        throw new DomainException('पूरी मीडिया सूची नहीं मिली। फिर कोशिश करें।');
    }
    $db->beginTransaction();
    $parent = $db->prepare('SELECT title_hi,body_hi,title_en,body_en,title_mai,body_mai
        FROM dashboard_notices WHERE id=? FOR UPDATE');
    $parent->execute([$id]);
    $notice = $parent->fetch(PDO::FETCH_ASSOC);
    if (!$notice) throw new DomainException('नोटिस नहीं मिला।');
    $rows = pjMediaList($db, $id, true);
    if (!hash_equals(pjNoticeVersion($rows), (string)($_POST['version'] ?? ''))) {
        throw new DomainException('मीडिया बदल चुका है। संपादक बंद करके दोबारा खोलें।');
    }
    if (!$items && noticeText($notice,'title') === '' && noticeText($notice,'body') === '') {
        throw new DomainException('आखिरी मीडिया हटाने से पहले नोटिस में टेक्स्ट सेव करें।');
    }
    $old = array_column($rows, null, 'id');
    $retired = [];
    $update = $db->prepare('UPDATE dashboard_notice_media SET media_type=?,media_path=?,poster_path=?,display_order=? WHERE id=? AND notice_id=?');
    $insert = $db->prepare('INSERT INTO dashboard_notice_media(media_type,media_path,poster_path,display_order,notice_id) VALUES(?,?,?,?,?)');
    $delete = $db->prepare('DELETE FROM dashboard_notice_media WHERE id=? AND notice_id=?');
    foreach (array_values($items) as $i=>$item) {
        $rid = (int)($item['id'] ?? 0);
        $before = $old[$rid] ?? null;
        if ($rid && !$before) throw new DomainException('पुराना मीडिया नहीं मिला। संपादक फिर खोलें।');
        unset($old[$rid]);
        $poster = null;
        switch ($item['mode'] ?? '') {
        case 'keep':
            if (!$before) throw new DomainException('नए मीडिया की फ़ाइल या लिंक चुनें।');
            $type = $before['media_type']; $path = $before['media_path']; $poster = $before['poster_path'];
            break;
        case 'link':
            $path = pjNoticeYoutube(trim((string)($item['url'] ?? '')));
            if (!$path) throw new DomainException('YouTube लिंक दें।');
            $type = 'youtube';
            break;
        case 'file':
            $f = $_FILES['upload_'.$i] ?? [];
            if (($f['error'] ?? -1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
                throw new DomainException('एक फ़ाइल पूरी नहीं मिली। फ़ाइल का आकार और अपलोड सीमा जाँचें।');
            }
            [$type,$ext] = pjNoticeFileType($f['tmp_name']);
            if (!is_dir($dir) && !@mkdir($dir,0755,true) && !is_dir($dir)) throw new DomainException('अपलोड फ़ोल्डर उपलब्ध नहीं है।');
            $name = bin2hex(random_bytes(16)).'.'.$ext;
            $dest = $dir.'/'.$name;
            if (!move_uploaded_file($f['tmp_name'],$dest)) throw new DomainException('फ़ाइल सेव नहीं हुई।');
            $written[] = $dest;
            $path = 'uploads/dashboard_notices/'.$name;
            break;
        default:
            throw new DomainException('मीडिया विकल्प जाँचें।');
        }
        if ($before) {
            $update->execute([$type,$path,$poster,$i,$rid,$id]);
            if ($item['mode'] !== 'keep') array_push($retired,$before['media_path'],$before['poster_path']);
        } else {
            $insert->execute([$type,$path,$poster,$i,$id]);
        }
    }
    foreach ($old as $r) {
        $delete->execute([$r['id'],$id]);
        array_push($retired,$r['media_path'],$r['poster_path']);
    }
    $packet = pjMediaPacket(pjMediaList($db,$id));
    $db->commit();
    $written = [];
    // Allocated upload paths are unique. Older shared assets may still be referenced.
    try {
        $refs = $db->prepare('SELECT COUNT(*) FROM dashboard_notice_media WHERE media_path=? OR poster_path=?');
        foreach (array_unique($retired) as $p) {
            if (!pjLocalMedia($p)) continue;
            $refs->execute([$p,$p]);
            if ((int)$refs->fetchColumn() === 0) {
                $file = $dir.'/'.basename($p);
                if (is_file($file) && !@unlink($file)) error_log('PJMC notice media cleanup failed: '.basename($p));
            }
        }
    } catch (Throwable $e) { error_log('PJMC notice media cleanup: '.$e->getMessage()); }
    return $packet;
}

/* Render the proposed publication inside the admin-only preview frame. */
if (isset($_GET['student_preview'])) {
    header('X-Frame-Options: SAMEORIGIN');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($_POST['token'] ?? null)
        || empty($_SESSION['notice_draft_token']) || !hash_equals($_SESSION['notice_draft_token'], $_POST['token'])) {
        http_response_code(403);
        exit('पेज रीफ़्रेश करके प्रीव्यू फिर खोलें।');
    }
    $pjStories = [];
    $previewError = '';
    try {
        $input = json_decode((string)($_POST['notice_set'] ?? ''), true);
        $conn->beginTransaction();
        $records = pjNoticeRows($conn);
        if (!is_array($input) || count($input) !== count($records)
            || !hash_equals(pjNoticeVersion($records), (string)($_POST['version'] ?? ''))) {
            throw new DomainException('सूची बदल गई है। पेज रीफ़्रेश करके फिर प्रीव्यू खोलें।');
        }
        $byId = array_column($records, null, 'id');
        $clock = new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata'));
        $now = $clock->format('Y-m-d H:i:s');
        foreach ($input as $item) {
            $id = (int)($item['id'] ?? 0);
            if (!isset($byId[$id])) throw new DomainException('नोटिस सूची फिर खोलें।');
            $row = $byId[$id];
            unset($byId[$id]);
            if (($item['status'] ?? '') !== 'published') continue;
            $expires = $item['expires'] ?? '';
            if ($expires !== '' && $expires <= $clock->format('Y-m-d\TH:i')) continue;
            if ($row['status'] !== 'published' || !$row['published_at']) $row['published_at'] = $now;
            if ($row['published_at'] > $now) continue;
            $texts = noticeValues($item,$row);
            foreach (['title_hi','body_hi','title_en','body_en','title_mai','body_mai'] as $i=>$field) {
                $row[$field] = $texts[$i];
            }
            $row['media'] = [];
            $pjStories[$id] = $row;
        }
        if ($pjStories) {
            $ids = array_keys($pjStories);
            $marks = implode(',', array_fill(0,count($ids),'?'));
            $media = $conn->prepare("SELECT notice_id,media_type,media_path,poster_path FROM dashboard_notice_media
                WHERE notice_id IN ($marks) ORDER BY notice_id,display_order,id");
            $media->execute($ids);
            while ($asset = $media->fetch(PDO::FETCH_ASSOC)) {
                $type = $asset['media_type']; $path = $asset['media_path'];
                if (($type === 'photo' || $type === 'video') && pjLocalMedia($path)) {
                    $entry = ['type'=>$type,'src'=>'../'.$path];
                    if ($type === 'video' && pjLocalMedia($asset['poster_path'])) $entry['poster'] = '../'.$asset['poster_path'];
                } elseif ($type === 'youtube' && preg_match('~^https://www\.youtube\.com/watch\?v=([A-Za-z0-9_-]{11})$~D',$path,$yt)) {
                    $entry = ['type'=>'youtube','id'=>$yt[1]];
                } else { continue; }
                $pjStories[$asset['notice_id']]['media'][] = $entry;
            }
        }
        $conn->commit();
    } catch (Throwable $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        $pjStories = [];
        $previewError = 'प्रीव्यू लोड नहीं हुआ। पेज रीफ़्रेश करके फिर खोलें।';
        if ($e instanceof DomainException) $previewError = $e->getMessage();
        else error_log('PJMC admin slide preview: '.$e->getMessage());
    }
?>
<!doctype html><html lang="hi"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>नोटिस प्रीव्यू</title><style>
:root{--blue:#5b7fe0;--dark:#2f3746;--title:#3b4453}
*{box-sizing:border-box}
body{margin:0;background:#e8ecf1;color:var(--dark);font:16px/1.5 'Segoe UI',Roboto,Arial,sans-serif;padding:20px 16px}
h4{margin:0 0 14px;font-size:18px;color:var(--title)}
.card{padding:18px;background:#e8ecf1;border-radius:20px;box-shadow:7px 7px 16px #c3c9d1,-7px -7px 16px white}
#pj-notices .pj-next,#pj-notices .pj-prev{font-size:20px}

#pj-notices [hidden]{display:none!important}
#pj-notices button{border:0;border-radius:12px;font:inherit;font-weight:650;min-height:42px;padding:6px 12px;color:#34558f;background:#e1e8f4;cursor:pointer}
#pj-notices button:focus-visible{outline:3px solid var(--blue);outline-offset:2px}
#pj-notices button:disabled{opacity:.45;cursor:default}
#pj-notices .pj-bars{display:flex;gap:4px;margin-bottom:10px}
#pj-notices .pj-bars span{border-radius:4px;flex:1;height:4px;overflow:hidden;background:#cbd3e1}
#pj-notices .pj-bars i{display:block;height:100%;background:var(--blue);transform-origin:left;transform:scaleX(0)}
#pj-notices .pj-meta,#pj-notices .pj-nav,#pj-notices .pj-controls,#pj-notices .pj-zoom-tools{display:flex;align-items:center;justify-content:space-between;gap:6px}
#pj-notices .pj-meta{font-size:.82rem;color:#526176;margin-bottom:10px}
#pj-notices .pj-slide{touch-action:pan-y pinch-zoom;overflow-wrap:anywhere}
#pj-notices h5{font-size:1.12rem;color:var(--title);margin:0 0 8px}
#pj-notices .pj-body{white-space:pre-line;color:var(--dark);margin:0}
#pj-notices .pj-body.short{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:4;overflow:hidden}
#pj-notices .pj-more{background:transparent;padding-inline:0}
#pj-notices .pj-media{display:grid;gap:10px}
#pj-notices .pj-media:not(:empty){margin-top:12px}
#pj-notices .pj-photo{padding:0;overflow:hidden;background:#dce3ed}
#pj-notices .pj-photo img{width:100%;max-height:240px;object-fit:contain;display:block}
#pj-notices .pj-nav{margin-top:14px}
#pj-notices .pj-nav button{min-width:44px}
#pj-notices .pj-player{position:relative;background:#101b2a;border-radius:15px;overflow:hidden;color:#fff;aspect-ratio:16/9}
#pj-notices .pj-player video,#pj-notices iframe{display:block;width:100%;height:100%;object-fit:contain;border:0}
#pj-notices .pj-play{position:absolute;inset:0;width:100%;height:100%;background:transparent;color:white;font-size:1.55rem;display:grid;place-content:center}
#pj-notices .pj-play span{background:#253954cf;border:1px solid #ffffff61;border-radius:50%;width:54px;height:54px;display:grid;place-content:center}
#pj-notices .pj-controls{position:absolute;inset:auto 0 0;color:white;background:#132338df;backdrop-filter:blur(9px);padding:4px 8px;transition:opacity .18s;font:12px/1.3 system-ui,sans-serif}
#pj-notices .pj-controls button{background:transparent;color:white;padding:4px;min-width:36px;min-height:36px}
#pj-notices .pj-controls input{min-width:24px;width:20%;flex:1;accent-color:#93b8ff;touch-action:none}
#pj-notices .pj-player.playing .pj-play span{visibility:hidden}
#pj-notices .pj-player.quiet .pj-controls:not(:focus-within){opacity:0;pointer-events:none}
#pj-notices .pj-player:fullscreen,#pj-notices .pj-player.pj-expanded{background:#070d16;width:100%;height:100%;border-radius:0}
#pj-notices .pj-player.pj-expanded{position:fixed;inset:0;z-index:2147483646}
#pj-notices .pj-zoom{border:0;border-radius:16px;padding:12px;background:#152238;width:min(95vw,850px);max-height:94vh;color:white}
#pj-notices .pj-zoom::backdrop{background:#0b1423cc}
#pj-notices .pj-zoom-tools{justify-content:flex-end;margin-bottom:8px}
#pj-notices .pj-photo-scroll{overflow:auto;max-height:76vh}
#pj-notices .pj-photo-scroll img{display:block;width:100%;max-width:none;height:auto}

</style></head><body>
<?php if (!$pjStories): ?>
<p role="status"><?= pjNoticeEscape($previewError ?: 'दिखाने के लिए कोई ड्राफ्ट या प्रकाशित नोटिस नहीं है। स्थिति और समाप्ति समय जाँचें।') ?></p>
<?php else: ?>
<section class="section" id="pj-notices" aria-labelledby="pj-notice-heading">
<h4 class="section-title" id="pj-notice-heading" data-i18n="latest_notice">📢 नवीनतम सूचना</h4>
<div class="card shadow border-0 rounded-4"><div class="card-body">
    <div class="pj-bars" aria-hidden="true"></div>
    <div class="pj-meta"><time></time><span class="pj-count"></span></div>
    <article class="pj-slide">
        <h5></h5><p class="pj-body"></p><button type="button" class="pj-more"></button>
        <div class="pj-media"></div>
    </article>
    <nav class="pj-nav" aria-label="Notices">
        <button type="button" class="pj-prev">‹</button>
        <button type="button" class="pj-timer"></button>
        <button type="button" class="pj-next">›</button>
    </nav>
</div></div>
<dialog class="pj-zoom">
    <div class="pj-zoom-tools"><button type="button" class="pj-out">−</button><button type="button" class="pj-in">+</button><button type="button" class="pj-close">×</button></div>
    <div class="pj-photo-scroll"><img alt=""></div>
</dialog>
<script type="application/json" class="pj-data"><?= json_encode(array_values($pjStories), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
</section>
<script>
(() => {
    const root = document.getElementById('pj-notices');
    if (!root) return;
    const get = s => root.querySelector(s);
    const slides = JSON.parse(get('.pj-data').textContent);
    if (!slides.length) return;
    const words = {
        hi:['पिछला','अगला','रोकें','जारी रखें','पूरा पढ़ें','कम दिखाएँ','फोटो खोलें','चलाएँ','रोकें','आवाज़','पूरी स्क्रीन','बंद करें','वीडियो नहीं चल सका','YouTube पर खोलें','समय','ज़ूम बढ़ाएँ','ज़ूम घटाएँ'],
        en:['Previous','Next','Pause slides','Resume slides','Read more','Show less','Open photo','Play','Pause','Sound','Fullscreen','Close','Video unavailable','Open on YouTube','Seek','Zoom in','Zoom out'],
        mai:['पछिला','अगिला','रोकू','आगाँ बढ़ाउ','पूरा पढ़ू','कम देखाउ','फोटो खोलू','चलाउ','रोकू','आवाज','पूरा स्क्रीन','बंद करू','वीडियो नहि चलल','YouTube पर खोलू','समय','पैघ करू','छोट करू']
    };
    let lang = 'hi';
    try { const saved = localStorage.getItem('pjmc_language'); if (Object.prototype.hasOwnProperty.call(words,saved)) lang = saved; } catch (_) {}
    const tr = i => words[lang][i];
    const el = (tag, cls) => { const n = document.createElement(tag); n.className = cls; return n; };
    const button = (cls, text, label) => {
        const b = el('button',cls); b.type='button'; b.textContent=text; b.setAttribute('aria-label',label); return b;
    };
    const media = get('.pj-media'), bars = get('.pj-bars'), body = get('.pj-body');
    const zoom = get('.pj-zoom'), photo = zoom.querySelector('img');
    let index=0, elapsed=0, last=0, raf=0, held=false, manual=false, expanded=false;
    let visible=false, gesture=null, suppressClick=0, zoomFactor=1, fullBox=null;
    const many=slides.length>1;
    const segments=slides.map(() => {
        const segment=el('span',''), fill=el('i','');
        segment.append(fill); bars.append(segment); return fill;
    });
    function fraction(v) {
        segments[index].style.transform='scaleX('+Math.max(0,Math.min(1,v))+')';
    }
    function canAdvance() {
        return many && visible && !document.hidden && !held && !manual && !expanded
            && !zoom.open && !media.querySelector('.pj-player') && elapsed<8000;
    }
    function tick(now) {
        raf=0;
        if (!canAdvance()) { last=0; return; }
        elapsed += last ? Math.min(now-last,250) : 0;
        last=now;
        fraction(elapsed/8000);
        if (elapsed>=8000 && index<slides.length-1) { show(index+1); return; }
        if (elapsed<8000) raf=requestAnimationFrame(tick);
    }
    function restartClock() {
        if (raf) cancelAnimationFrame(raf);
        last=0; raf=0;
        if (canAdvance()) raf=requestAnimationFrame(tick);
    }
    function label(elm,i) { elm.setAttribute('aria-label',tr(i)); elm.title=tr(i); }
    function textFor(s, key) {
        for (const l of [lang,'hi','en','mai']) {
            const text=s[key+'_'+l];
            if (typeof text==='string' && text.trim()) return text;
        }
        return '';
    }
    function setText() {
        const s=slides[index], title=get('h5');
        title.textContent=textFor(s,'title'); title.hidden=!title.textContent;
        body.textContent=textFor(s,'body'); body.hidden=!body.textContent;
        body.classList.toggle('short',!expanded);
        const more=get('.pj-more');
        more.textContent=tr(expanded?5:4);
        more.hidden=!expanded && body.scrollHeight<=body.clientHeight+1;
        const time=get('time');
        time.dateTime=(s.published_at||'').replace(' ','T')+'+05:30';
        const date=new Date(time.dateTime);
        time.textContent=Number.isNaN(+date)?'':date.toLocaleDateString(lang==='en'?'en-IN':lang==='mai'?'mai-IN':'hi-IN',{day:'numeric',month:'short',year:'numeric',timeZone:'Asia/Kolkata'});
        label(get('.pj-prev'),0);label(get('.pj-next'),1);
        get('.pj-timer').textContent=tr(manual?3:2);
        label(get('.pj-in'),15);label(get('.pj-out'),16);label(get('.pj-close'),11);
        zoom.setAttribute('aria-label',tr(6));
        media.querySelectorAll('[data-word]').forEach(n=>label(n,Number(n.dataset.word)));
        media.querySelectorAll('.pj-youtube-link').forEach(n=>n.textContent=tr(13));
    }
    function stopMedia() {
        media.querySelectorAll('video').forEach(v=>v.pause());
        media.querySelectorAll('iframe').forEach(f=>f.remove());
    }
    function closeOverlay() {
        if (zoom.open) zoom.close();
        if (fullBox) { fullBox.classList.remove('pj-expanded'); fullBox=null; }
        restartClock();
    }
    function openOverlay(kind) {
        history.pushState(Object.assign({},history.state,{pjNoticeOverlay:kind}),'',location.href);
    }
    function dismiss() {
        if (history.state && history.state.pjNoticeOverlay) history.back();
        else closeOverlay();
    }
    window.addEventListener('popstate',closeOverlay);
    zoom.addEventListener('cancel',e=>{e.preventDefault();dismiss();});
    get('.pj-close').onclick=dismiss;
    function resizePhoto(by) {zoomFactor=Math.max(1,Math.min(4,zoomFactor+by));photo.style.width=(100*zoomFactor)+'%';}
    get('.pj-in').onclick=()=>resizePhoto(.5);
    get('.pj-out').onclick=()=>resizePhoto(-.5);
    photo.ondblclick=()=>resizePhoto(zoomFactor>1?-3:1);
    document.addEventListener('keydown',e=>{if(e.key==='Escape' && fullBox)dismiss();});
    function wordButton(cls,text,i) {
        const b=button(cls,text,tr(i)); b.dataset.word=i; return b;
    }
    const stamp=s=>{const n=Math.max(0,Math.floor(s||0));return Math.floor(n/60)+':'+String(n%60).padStart(2,'0');};
    function makePlayer(m) {
        const box=el('div','pj-player'), v=el('video','');
        v.playsInline=true;v.preload='metadata';v.src=m.src;
        if(m.poster)v.poster=m.poster;
        const play=wordButton('pj-play','',7), glyph=el('span','');
        glyph.textContent='▶';play.append(glyph);
        const controls=el('div','pj-controls'), clock=el('span',''), seek=el('input','');
        clock.textContent='0:00 / 0:00';
        seek.type='range';seek.min='0';seek.max='100';seek.step='.1';seek.value='0';
        seek.dataset.word=14;label(seek,14);
        const mute=wordButton('','🔊',9), full=wordButton('','⛶',10);
        controls.append(clock,seek,mute,full);box.append(v,play,controls);
        let timeout;
        function reveal() {
            box.classList.remove('quiet');clearTimeout(timeout);
            if (!v.paused) timeout=setTimeout(()=>box.classList.add('quiet'),2300);
        }
        box.onpointermove=reveal;
        v.onplay=()=>{
            media.querySelectorAll('video').forEach(other=>{if(other!==v)other.pause();});
            media.querySelectorAll('iframe').forEach(f=>{const host=f.parentNode;f.remove();host.querySelector('button').hidden=false;});
            box.classList.add('playing'); play.dataset.word=8;label(play,8);reveal();
        };
        v.onpause=()=>{
            box.classList.remove('playing','quiet');clearTimeout(timeout);
            play.dataset.word=7;label(play,7);
        };
        const sync=()=>{
            if (!Number.isFinite(v.duration)||!v.duration) return;
            clock.textContent=stamp(v.currentTime)+' / '+stamp(v.duration);
            seek.value=100*v.currentTime/v.duration;
            if(v.currentTime>0)fraction(v.currentTime/v.duration);
        };
        v.ontimeupdate=sync;v.onloadedmetadata=sync;
        v.onended=()=>{
            if (fullBox || document.fullscreenElement || zoom.open) return;
            if(index<slides.length-1 && !media.querySelector('.pj-youtube') &&
                Array.from(media.querySelectorAll('video')).every(other=>other.ended))show(index+1);
        };
        play.onclick=async()=>{
            if(!v.paused) {v.pause();return;}
            try {await v.play();} catch (_) {if(box.isConnected)clock.textContent=tr(12);}
        };
        v.onerror=()=>{clock.textContent=tr(12);box.classList.remove('quiet');};
        seek.oninput=()=>{if(Number.isFinite(v.duration))v.currentTime=Number(seek.value)*v.duration/100;reveal();};
        mute.onclick=()=>{v.muted=!v.muted;mute.textContent=v.muted?'🔇':'🔊';mute.setAttribute('aria-pressed',String(v.muted));reveal();};
        full.onclick=async()=>{
            if(fullBox) {dismiss();return;}
            if(document.fullscreenElement) {await document.exitFullscreen();return;}
            try {await box.requestFullscreen();}
            catch (_) {fullBox=box;box.classList.add('pj-expanded');openOverlay('video');}
        };
        return box;
    }
    function addMedia(m) {
        if(m.type==='video'){media.append(makePlayer(m));return;}
        if(m.type==='photo'){
            const b=wordButton('pj-photo','',6), img=el('img','');
            img.src=m.src;img.alt='';img.loading='lazy';b.append(img);media.append(b);
            b.onclick=()=>{park();zoomFactor=1;photo.style.width='100%';photo.src=m.src;zoom.showModal();openOverlay('photo');restartClock();};
            return;
        }
        const box=el('div','pj-player pj-youtube'), b=wordButton('pj-play','',7),g=el('span','');
        g.textContent='▶'; b.append(g);box.append(b);media.append(box);
        const link=el('a','pj-youtube-link');link.textContent=tr(13);
        link.href='https://www.youtube.com/watch?v='+m.id;link.target='_blank';link.rel='noopener noreferrer';media.append(link);
        b.onclick=()=>{
            media.querySelectorAll('video').forEach(v=>v.pause());
            media.querySelectorAll('iframe').forEach(f=>{const host=f.parentNode;f.remove();host.querySelector('button').hidden=false;});
            const frame=el('iframe','');frame.allow='autoplay; fullscreen';frame.allowFullscreen=true;
            frame.title='YouTube';frame.src='https://www.youtube-nocookie.com/embed/'+m.id+'?autoplay=1&playsinline=1';
            b.hidden=true;box.append(frame);
        };
    }
    function show(i) {
        if(i<0||i>=slides.length)return;
        stopMedia();media.replaceChildren();index=i;elapsed=0;expanded=false;manual=false;
        slides[i].media.forEach(addMedia);
        segments.forEach((f,k)=>f.style.transform='scaleX('+(k<i?1:0)+')');
        bars.hidden=!many;get('.pj-nav').hidden=!many;get('.pj-count').textContent=many?(i+1)+'/'+slides.length:'';
        get('.pj-prev').disabled=i===0;get('.pj-next').disabled=i===slides.length-1;
        get('.pj-timer').hidden=!!media.querySelector('.pj-player');
        setText();restartClock();
    }
    get('.pj-prev').onclick=()=>show(index-1);get('.pj-next').onclick=()=>show(index+1);
    get('.pj-more').onclick=()=>{expanded=!expanded;setText();restartClock();};
    get('.pj-timer').onclick=()=>{manual=!manual;setText();restartClock();};
    const region=get('.pj-slide');
    region.onpointerdown=e=>{
        if(!e.isPrimary || e.target.closest('.pj-controls,iframe,input') || fullBox || document.fullscreenElement)return;
        gesture={x:e.clientX,y:e.clientY};held=true;restartClock();
    };
    function finish(e) {
        if(!gesture)return;
        const dx=e.clientX-gesture.x,dy=e.clientY-gesture.y;
        gesture=null;held=false;restartClock();
        if(e.type==='pointerup' && Math.abs(dx)>50 && Math.abs(dx)>Math.abs(dy)*1.3){
            suppressClick=performance.now()+450;show(index+(dx<0?1:-1));
        }
    }
    window.addEventListener('pointerup',finish);
    window.addEventListener('pointercancel',finish);
    region.addEventListener('click',e=>{
        if(performance.now()<suppressClick){e.preventDefault();e.stopImmediatePropagation();}
    },true);
    function park() {
        stopMedia();
        media.querySelectorAll('.pj-youtube button').forEach(b=>b.hidden=false);
        held=false;gesture=null;last=0;
    }
    document.addEventListener('visibilitychange',()=>{if(document.hidden)park();restartClock();});
    window.addEventListener('pagehide',park);
    window.addEventListener('pjmc-notice-language',e=>{if(words[e.detail]){lang=e.detail;setText();}});
    window.addEventListener('resize',setText);
    new IntersectionObserver(([entry])=>{
        visible=entry.isIntersecting;
        if(!visible && !fullBox && !document.fullscreenElement && !zoom.open)park();
        restartClock();
    }).observe(root);
    show(0);
})();
</script>

<?php endif; ?>
<script>
window.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !document.querySelector('dialog[open],.pj-expanded') && !document.fullscreenElement) {
        parent.postMessage('pj-notice-preview-close',location.origin);
    }
}, true);
</script>
</body></html>
<?php
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['media_for'])) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $id = (int)$_GET['media_for'];
        $check = $conn->prepare('SELECT id FROM dashboard_notices WHERE id=?');
        $check->execute([$id]);
        if (!$check->fetchColumn()) { http_response_code(404); echo '{}'; exit; }
        echo json_encode(pjMediaPacket(pjMediaList($conn,$id)), JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (Throwable $e) { error_log($e->getMessage()); http_response_code(500); echo '{}'; }
    exit;
}
$token = $_SESSION['notice_draft_token'] ?? bin2hex(random_bytes(24));
$_SESSION['notice_draft_token'] = $token;
$dir = dirname(__DIR__) . '/uploads/dashboard_notices';
$error = '';
$flash = $_SESSION['notice_draft_flash'] ?? '';
unset($_SESSION['notice_draft_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $written = [];
    $ajax = in_array($_SERVER['HTTP_X_PJMC_REQUEST'] ?? '', ['draft','media'], true);
    try {
        if (!$_POST && !$_FILES) throw new DomainException('अपलोड सर्वर की सीमा से बड़ा है। छोटी फ़ाइल चुनें।');
        if (!is_string($_POST['token'] ?? null) || !hash_equals($token, $_POST['token'])) {
            throw new DomainException('यह फ़ॉर्म पुराना है। पेज रीफ़्रेश करके नए ड्राफ्ट देखें।');
        }
        if (($_POST['action'] ?? '') === 'media') {
            $packet = pjSaveMedia($conn, (int)($_POST['notice_id'] ?? 0), $dir, $written);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($packet, JSON_INVALID_UTF8_SUBSTITUTE);
            exit;
        }
        if (($_POST['action'] ?? '') === 'manage') {
            pjSaveNoticeSet($conn);
            $_SESSION['notice_draft_flash'] = 'नोटिस का क्रम और प्रकाशन स्थिति सेव हो गई।';
            header('Location: dashboard_notices.php#notice-manager', true, 303);
            exit;
        }
        $values = noticeValues($_POST);
        $youtube = pjNoticeYoutube(trim((string)($_POST['youtube'] ?? '')));
        $media = [];
        $files = $_FILES['media'] ?? [];
        foreach (($files['error'] ?? []) as $i => $code) {
            if ($code === UPLOAD_ERR_NO_FILE) continue;
            if ($code !== UPLOAD_ERR_OK || !is_uploaded_file($files['tmp_name'][$i])) {
                throw new DomainException('एक फ़ाइल पूरी अपलोड नहीं हुई। आकार और कनेक्शन जाँचें।');
            }
            $tmp = $files['tmp_name'][$i];
            [$type, $ext] = pjNoticeFileType($tmp);
            $media[] = [$type, $tmp, bin2hex(random_bytes(16)).'.'.$ext];
        }
        $expected = $_POST['file_count'] ?? '';
        if ($expected !== '' && count($media) !== (int)$expected) {
            throw new DomainException('सर्वर को सभी फ़ाइलें नहीं मिलीं। एक बार में कम फ़ाइलें चुनें।');
        }
        if (!array_filter($values, static function ($v) { return $v !== null && $v !== ''; }) && !$media && !$youtube) {
            throw new DomainException('टेक्स्ट, फोटो, वीडियो या YouTube लिंक में से कुछ जोड़ें।');
        }
        if ($media && !is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new DomainException('uploads/dashboard_notices फ़ोल्डर में लिखने की अनुमति चाहिए।');
        }

        $conn->beginTransaction();
        $insert = $conn->prepare("INSERT INTO dashboard_notices
            (title_hi,body_hi,title_en,body_en,title_mai,body_mai,status)
            VALUES (?,?,?,?,?,?,'draft')");
        $insert->execute($values);
        $id = (int)$conn->lastInsertId();
        $attach = $conn->prepare("INSERT INTO dashboard_notice_media
            (notice_id,media_type,media_path,display_order) VALUES (?,?,?,?)");
        foreach ($media as $order => [$type, $tmp, $file]) {
            $dest = $dir.'/'.$file;
            if (!move_uploaded_file($tmp, $dest)) {
                throw new DomainException('फ़ाइल सेव नहीं हुई। uploads फ़ोल्डर की अनुमति जाँचें।');
            }
            $written[] = $dest;
            $attach->execute([$id, $type, 'uploads/dashboard_notices/'.$file, $order]);
        }
        if ($youtube !== '') $attach->execute([$id, 'youtube', $youtube, count($media)]);
        $conn->commit();
        $written = [];
        unset($_SESSION['notice_draft_token']);
        $_SESSION['notice_draft_flash'] = 'ड्राफ्ट #'.$id.' सेव हो गया।';
        if ($ajax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['saved'=>true]);
        } else {
            header('Location: dashboard_notices.php', true, 303);
        }
        exit;
    } catch (Throwable $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        foreach ($written as $file) if (is_file($file)) @unlink($file);
        if (!($e instanceof DomainException)) error_log('PJMC notice: '.$e->getMessage());
        $error = $e instanceof DomainException ? $e->getMessage() : 'ड्राफ्ट सेव नहीं हुआ। पार्ट 1 की दोनों टेबल और सर्वर लॉग जाँचें।';
        if ($ajax) {
            http_response_code(422);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error'=>$error], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }
}
$noticeRows = [];
try {
    $noticeRows = pjNoticeRows($conn);
} catch (PDOException $e) {
    error_log('PJMC draft list: '.$e->getMessage());
    if (!$error) $error = 'ड्राफ्ट सूची लोड नहीं हुई। पार्ट 1 की दोनों टेबल जाँचें।';
}
$statusNames = ['draft'=>'ड्राफ्ट','published'=>'प्रकाशित','hidden'=>'छिपा हुआ'];
$counts = array_count_values(array_column($noticeRows, 'status'));
$nowIndia = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s');
$activeCount = count(array_filter($noticeRows, static function ($row) use ($nowIndia) {
    return $row['status'] === 'published' && $row['published_at'] && $row['published_at'] <= $nowIndia
        && (!$row['expires_at'] || $row['expires_at'] > $nowIndia);
}));
?>
<!doctype html>
<html lang="hi"><head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>डैशबोर्ड नोटिस · PJMC Admin</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<style>
body.notice-admin{margin:0;background:#eaf0f7;color:#24334a;font:16px/1.55 system-ui,sans-serif}
.notice-admin .main-content{background:radial-gradient(ellipse at 85% 0,#d6e3ff,transparent 45%),#ecf1f7}
#studio{max-width:1220px;margin:auto;padding:clamp(18px,3vw,46px);--ink:#263751;--muted:#526781;--edge:#cfdae8;--blue:#345fac}
#studio *{box-sizing:border-box}
#studio h1,#studio h2,#studio p,#studio h3{margin:0}
#studio h1{font-size:clamp(26px,3vw,40px);letter-spacing:-.035em;line-height:1.3}
#studio h2{font-size:1.15rem}
#studio .crumb,#studio .quiet{color:var(--muted);font-size:.88rem}
#studio a{color:var(--blue)}
#studio .crumb{display:inline-block;margin-bottom:9px;text-decoration:none}
#studio .totals{display:flex;flex-wrap:wrap;gap:8px;margin:14px 0 20px}
#studio .totals span{padding:5px 12px;border:1px solid var(--edge);border-radius:30px;background:#f7faff;color:#465b79;font-size:.88rem}
#studio .totals b{color:var(--ink);font-variant-numeric:tabular-nums}
#studio .workarea{display:grid;grid-template-columns:minmax(0,1.15fr) minmax(0,.85fr);align-items:start;gap:18px}
#studio .panel{min-width:0;padding:clamp(16px,2.1vw,26px);border:1px solid #ffffffd9;border-radius:22px;background:#fbfdffeb;box-shadow:0 9px 26px #2c4b7510,inset 0 1px #fff}
#studio .card-head{display:flex;align-items:center;gap:11px;margin-bottom:17px}
#studio .icon{width:38px;height:38px;flex:none;display:grid;place-items:center;border-radius:13px;background:#e6edfd;color:#4269b4}
#studio label{display:block;margin:12px 0 0;font-size:.89rem;font-weight:650}
#studio input:not([type=hidden]),#studio textarea,#studio select{display:block;width:100%;margin-top:5px;padding:10px 12px;color:var(--ink);background:#fff;border:1px solid var(--edge);border-radius:11px;font:inherit;font-weight:400}
#studio textarea{resize:vertical}
#studio :is(button,summary,select){cursor:pointer}
#studio button{min-height:42px;padding:8px 14px;border:1px solid var(--edge);border-radius:11px;background:#edf2fb;color:#334f79;font:inherit;font-weight:650}
#studio .primary{background:#365fae;border-color:#365fae;color:#fff}
#studio button:disabled{opacity:.42;cursor:default}
#studio :focus-visible{outline:3px solid #6489d9;outline-offset:2px}
#studio .attach{padding:9px 12px;border:1px dashed #a9bedb;border-radius:12px;background:#edf3fc}
#studio .attach input{padding:4px 0;border:0;background:transparent}
#studio input::file-selector-button{border:0;border-radius:7px;padding:6px 10px;background:#dde7f8;color:#2f548f}
#studio .actions{display:flex;align-items:center;gap:9px;flex-wrap:wrap;margin-top:16px}
#studio progress{width:100%;accent-color:var(--blue)}
#studio .preview-card{color:#f4f8ff;background:linear-gradient(145deg,#263d66,#172a49);border-color:#3c5274;box-shadow:0 12px 30px #223d6725}
#studio .preview-card .icon{color:#c6d9ff;background:#ffffff16}
#studio .sample{padding:16px 0 0;border-top:1px solid #ffffff34;overflow-wrap:anywhere}
#studio .sample h3{font-size:1.32rem;color:#fff}
#studio .sample p{white-space:pre-wrap;color:#dbe6fa;margin-top:7px}
#studio #preview{display:grid;gap:8px}
#studio #preview img,#studio #preview video{width:100%;max-height:265px;object-fit:contain;border-radius:11px;background:#15243b;margin-top:10px}
#studio #preview-yt{color:#c5dbff}
#studio #notice-manager{margin-top:18px}
#studio article{border-top:1px solid var(--edge);padding:13px 0}
#studio .row-head{display:flex;gap:10px;align-items:center;justify-content:space-between}
#studio .row-head strong{overflow-wrap:anywhere;min-width:0}
#studio .arrows{display:flex;gap:5px;flex:none}
#studio .arrows button{min-width:40px;padding:5px}
#studio .row-options{display:flex;align-items:start;gap:16px;margin-top:6px;flex-wrap:wrap}
#studio .row-options>label{margin:0}
#studio .row-options details{flex:1;min-width:min(100%,175px);padding-top:5px}
#studio summary{font-weight:650;color:var(--blue);padding:6px 0}
#studio #feedback:not(:empty){padding:10px 14px;border-left:3px solid var(--blue);background:#fff;border-radius:8px;margin-bottom:14px}
#studio [hidden]{display:none!important}
@media(max-width:1080px){#studio .workarea{grid-template-columns:minmax(0,1fr)}}
@media(max-width:768px){#studio{padding:68px 13px 40px}#studio .panel{border-radius:18px}}
#set-dialog{box-sizing:border-box;width:min(96vw,540px);max-height:94vh;overflow:auto;padding:16px;border:1px solid #d4dfef;border-radius:20px;color:#263751;background:#f8faff}
#set-dialog::backdrop{background:#14253bbb}
#set-dialog .quiet{margin:8px 0 12px}
#set-frame iframe{display:block;border:0;width:100%;height:min(65vh,610px);border-radius:14px;background:#e8ecf1}
#media-editor{box-sizing:border-box;width:min(94vw,650px);max-height:88vh;overflow:auto;padding:clamp(14px,3vw,25px);border:1px solid #d8e2f1;border-radius:19px;color:#263751;background:#f6f9ff;box-shadow:0 18px 70px #13274530}
#media-editor::backdrop{background:#11243d99}
#media-editor .asset{margin-top:12px;padding:13px;border-radius:13px;border:1px solid var(--edge);background:white}
#media-editor .asset img,#media-editor .asset video{display:block;max-height:160px;max-width:100%;margin-top:8px;border-radius:8px}
#studio #media-editor .pick{position:relative;margin:0;padding:8px 12px;border:1px solid var(--edge);border-radius:11px;background:#edf2fb;color:#334f79}
#media-editor .pick input{position:absolute;inset:0;opacity:0;width:100%;height:100%;cursor:pointer}
#media-editor .pick:focus-within{outline:2px solid var(--blue)}
#media-feedback{margin-top:12px!important}
</style></head>
<body class="notice-admin">
<?php require __DIR__.'/includes/sidebar.php'; ?>
<div class="main-content"><main id="studio">
<a href="dashboard.php" class="crumb">← एडमिन डैशबोर्ड</a>
<h1>डैशबोर्ड नोटिस</h1>
<div class="totals">
<span>कुल नोटिस <b><?= count($noticeRows) ?></b></span>
<span>अभी प्रकाशित <b><?= $activeCount ?></b></span>
<span>ड्राफ्ट <b><?= (int)($counts['draft'] ?? 0) ?></b></span>
</div>
<p id="feedback" role="status"><?= pjNoticeEscape($error ?: $flash) ?></p>
<div class="workarea">
<form class="panel" method="post" enctype="multipart/form-data" id="draft">
<div class="card-head"><span class="icon" aria-hidden="true"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="m15 4 5 5M4 20l4-1L20 7a2.8 2.8 0 0 0-4-4L4 15z"/></svg></span><h2>नया नोटिस</h2></div>
<input type="hidden" name="token" value="<?= pjNoticeEscape($token) ?>">
<label>शीर्षक<input name="title" maxlength="255" value="<?= pjNoticeEscape($_POST['title'] ?? '') ?>"></label>
<label>संदेश<textarea name="body" rows="3"><?= pjNoticeEscape($_POST['body'] ?? '') ?></textarea></label>
<label class="attach">फोटो या MP4 जोड़ें<input id="media" type="file" name="media[]" multiple accept="image/jpeg,image/png,image/webp,video/mp4"></label>
<small class="quiet">प्रति फ़ाइल <?= pjNoticeEscape(ini_get('upload_max_filesize')) ?> · कुल अपलोड <?= pjNoticeEscape(ini_get('post_max_size')) ?></small>
<label>YouTube लिंक<input type="url" name="youtube" value="<?= pjNoticeEscape($_POST['youtube'] ?? '') ?>"></label>
<progress max="100" id="progress" hidden></progress>
<div class="actions"><button class="primary" id="save">ड्राफ्ट सेव करें</button></div>
</form>
<section class="panel preview-card">
<div class="card-head"><span class="icon" aria-hidden="true"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg></span><h2>ड्राफ्ट प्रीव्यू</h2></div>
<div class="sample"><h3 id="preview-title"></h3><p id="preview-body"></p>
<div id="preview"></div><a id="preview-yt" target="_blank" rel="noopener noreferrer" hidden>YouTube वीडियो खोलें ↗</a></div>
</section></div>
<section id="notice-manager" class="panel">
<div class="card-head"><span class="icon" aria-hidden="true"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="m3 8 9-5 9 5-9 5zM3 12l9 5 9-5M3 16l9 5 9-5"/></svg></span><h2>नोटिस प्रबंधित करें</h2></div>
<?php if (!$noticeRows): ?><p>ड्राफ्ट सेव करने पर वह यहाँ दिखेगा।</p>
<?php else: ?>
<form method="post" id="manage-set">
<input type="hidden" name="token" value="<?= pjNoticeEscape($token) ?>">
<input type="hidden" name="action" value="manage">
<input type="hidden" name="version" value="<?= pjNoticeEscape(pjNoticeVersion($noticeRows)) ?>">
<input type="hidden" name="notice_set">
<div id="manage-list">
<?php foreach ($noticeRows as $n): ?>
<article data-notice-id="<?= (int)$n['id'] ?>">
<div class="row-head"><strong>#<?= (int)$n['id'] ?> · <?= pjNoticeEscape(noticeText($n,'title') !== '' ? noticeText($n,'title') : 'बिना शीर्षक') ?></strong>
<div class="arrows"><button type="button" data-step="-1" aria-label="ऊपर करें">↑</button><button type="button" data-step="1" aria-label="नीचे करें">↓</button></div></div>
<div class="row-options"><label>स्थिति<select data-key="status">
<?php foreach ($statusNames as $key=>$label): ?>
<option value="<?= $key ?>" <?= $n['status']===$key ? 'selected' : '' ?>><?= $label ?></option>
<?php endforeach; ?></select></label>
<button class="media-open" type="button" data-id="<?= (int)$n['id'] ?>">मीडिया संपादित करें</button>
<details><summary>संपादित करें</summary>
<label>शीर्षक<input data-key="title" maxlength="255" value="<?= pjNoticeEscape(noticeText($n,'title')) ?>"></label>
<label>संदेश<textarea data-key="body" rows="3"><?= pjNoticeEscape(noticeText($n,'body')) ?></textarea></label>
<label>समाप्ति समय (भारत)<input type="datetime-local" data-key="expires" value="<?= pjNoticeEscape(str_replace(' ','T',substr((string)$n['expires_at'],0,16))) ?>"></label>
</details></div></article>
<?php endforeach; ?></div>
<div class="actions"><button type="button" id="preview-set">विद्यार्थी जैसा देखें</button><button>बदलाव सेव करें</button><button class="primary" name="batch" value="publish">सभी ड्राफ्ट प्रकाशित करें</button></div>
</form><?php endif; ?></section>
<dialog id="set-dialog" aria-labelledby="set-title">
<header class="row-head"><h2 id="set-title">विद्यार्थी प्रीव्यू</h2><button type="button" id="close-set" aria-label="प्रीव्यू बंद करें">×</button></header>
<p class="quiet">यदि अभी सभी ड्राफ्ट प्रकाशित करें, तो यह क्रम दिखेगा। छिपे और समाप्त नोटिस बाहर हैं।</p>
<div id="set-frame"></div>
</dialog>
<dialog id="media-editor" aria-labelledby="media-caption">
<header class="row-head"><h2 id="media-caption">मीडिया संपादित करें</h2><button type="button" id="media-close" aria-label="बंद करें">×</button></header>
<p class="quiet">ऊपर रखा मीडिया पहले दिखेगा। बदलाव लागू करने के लिए “मीडिया सेव करें” दबाएँ।</p>
<div id="media-list"></div>
<div class="actions">
<label class="pick">फोटो / MP4 जोड़ें<input id="media-add" type="file" multiple accept="image/jpeg,image/png,image/webp,video/mp4"></label>
<button type="button" id="media-link">YouTube जोड़ें</button>
</div>
<p id="media-feedback" role="status"></p>
<div class="actions"><button class="primary" type="button" id="media-apply">मीडिया सेव करें</button></div>
</dialog>
<script>
(() => {
    const by = id => document.getElementById(id);
    const dialog=by('media-editor'), list=by('media-list'), status=by('media-feedback');
    const apply=by('media-apply'), add=by('media-add'), link=by('media-link');
    const endpoint='dashboard_notices.php';
    let rows=[], version='', id=0, dirty=false, busy=false, ready=false, generation=0;
    const types={photo:'फोटो',video:'MP4 वीडियो',youtube:'YouTube'};
    const accepts='image/jpeg,image/png,image/webp,video/mp4';
    function release(row) { if(row.local) URL.revokeObjectURL(row.local); }
    function sync() {
        apply.disabled=!ready || busy || !dirty;
        add.disabled=link.disabled=!ready || busy;
        list.inert=busy; by('media-close').disabled=busy;
    }
    function changed() {dirty=true; status.textContent='बदलाव सेव करने बाकी हैं।';sync();}
    function closeEditor() {
        if (busy || (dirty && !confirm('बिना सेव किए बदलाव छोड़ें?'))) return;
        generation++;dialog.close();
    }
    by('media-close').onclick=closeEditor;
    dialog.addEventListener('cancel',e=>{e.preventDefault();closeEditor();});
    dialog.addEventListener('close',()=>{list.replaceChildren();rows.forEach(release);rows=[];});
    function action(parent,label,fn) {
        const b=document.createElement('button');b.type='button';b.textContent=label;b.onclick=fn;parent.append(b);return b;
    }
    function fileRow(file,id=0) {
        return {id,mode:'file',file,type:file.type.startsWith('video/') || /\.mp4$/i.test(file.name)?'video':'photo',local:URL.createObjectURL(file)};
    }
    function render() {
        list.replaceChildren();
        if (!rows.length) list.textContent='इस नोटिस में अभी कोई मीडिया नहीं है।';
        rows.forEach((row,i)=>{
            const item=document.createElement('div');item.className='asset';
            const title=document.createElement('strong');title.textContent=(i+1)+'. '+(types[row.type]||'मीडिया');
            item.append(title);
            if (row.type==='youtube') {
                const input=document.createElement('input');input.type='url';input.placeholder='https://youtu.be/…';
                input.setAttribute('aria-label','YouTube लिंक');input.value=row.url || '';
                input.oninput=()=>{row.mode='link';row.url=input.value;changed();};
                item.append(input);
            } else if(row.local || row.src) {
                const el=document.createElement(row.type==='video'?'video':'img');
                if(row.type==='video'){el.controls=true;el.preload='metadata';}else{el.alt='नोटिस फोटो '+(i+1);el.loading='lazy';}
                el.src=row.local||row.src;item.append(el);
            }
            const bar=document.createElement('div');bar.className='actions';
            const replace=document.createElement('label');replace.className='pick';replace.textContent='फ़ाइल बदलें';
            const pick=document.createElement('input');pick.type='file';pick.accept=accepts;
            pick.onchange=()=>{if(!pick.files.length)return;release(row);rows[i]=fileRow(pick.files[0],row.id);changed();render();};
            replace.append(pick);bar.append(replace);
            if(row.type!=='youtube') action(bar,'लिंक से बदलें',()=>{release(row);rows[i]={id:row.id,mode:'link',type:'youtube',url:''};changed();render();list.children[i].querySelector('input[type=url]').focus();});
            const move=step=>{[rows[i],rows[i+step]]=[rows[i+step],rows[i]];changed();render();};
            action(bar,'↑',()=>move(-1)).disabled=i===0;
            action(bar,'↓',()=>move(1)).disabled=i===rows.length-1;
            action(bar,'हटाएँ',()=>{release(row);rows.splice(i,1);changed();render();});
            item.append(bar);list.append(item);
        });
        sync();
    }
    document.querySelectorAll('.media-open').forEach(b=>b.onclick=async()=>{
        const key=++generation;
        id=Number(b.dataset.id);dirty=busy=ready=false;
        by('media-caption').textContent='मीडिया संपादित करें · #'+id;
        status.textContent='मीडिया खुल रहा है…';list.replaceChildren();sync();dialog.showModal();
        try {
            const res=await fetch(endpoint+'?media_for='+id,{cache:'no-store'});
            if(!res.ok)throw Error('सूची लोड नहीं हुई।');
            const data=await res.json();
            if(key!==generation)return;
            if(!Array.isArray(data.items))throw Error('सूची उपलब्ध नहीं है।');
            rows=data.items.map(r=>({...r,mode:'keep',url:r.type==='youtube'?r.src:''}));
            version=data.version;ready=true;status.textContent='';render();
        } catch(e) {if(key===generation)status.textContent='मीडिया नहीं खुला। लॉगिन जाँचकर फिर खोलें।';}
    });
    add.onchange=()=>{for(const f of add.files)rows.push(fileRow(f));add.value='';changed();render();};
    link.onclick=()=>{rows.push({id:0,type:'youtube',mode:'link',url:''});changed();render();list.lastElementChild.querySelector('input[type=url]').focus();};
    apply.onclick=async()=>{
        if(busy || !ready || !dirty)return;
        const form=new FormData();
        form.set('action','media');form.set('token',document.querySelector('#draft [name=token]').value);
        form.set('notice_id',id);form.set('version',version);form.set('items_count',rows.length);
        form.set('items',JSON.stringify(rows.map((r,i)=>{
            if(r.mode==='file') form.set('upload_'+i,r.file);
            return {id:r.id,mode:r.mode,url:r.url||''};
        })));
        busy=true;sync();status.textContent='मीडिया सेव हो रहा है…';
        try{
            const res=await fetch(endpoint,{method:'POST',headers:{'X-PJMC-Request':'media'},body:form});
            const data=await res.json();
            if(!res.ok || !Array.isArray(data.items))throw Error(data.error || 'सेव की पुष्टि नहीं मिली।');
            rows.forEach(release);rows=data.items.map(r=>({...r,mode:'keep',url:r.type==='youtube'?r.src:''}));
            version=data.version;dirty=false;status.textContent='मीडिया और क्रम सेव हो गए।';render();
        }catch(e){status.textContent=e instanceof SyntaxError?'जवाब नहीं मिला। फ़ाइल का आकार और लॉगिन जाँचें।':e.message;}
        finally{busy=false;sync();}
    };
})();
</script>
</main></div>
<script>
(() => {
    const byId = id => document.getElementById(id);
    const form = byId('draft'), files = byId('media'), preview = byId('preview');
    const feed = byId('feedback'), save = byId('save'), progress = byId('progress');
    function updatePreview() {
        byId('preview-title').textContent = form.elements.title.value.trim() || 'नोटिस का शीर्षक';
        byId('preview-body').textContent = form.elements.body.value.trim();
        const link = byId('preview-yt');
        link.hidden = true;
        link.removeAttribute('href');
        try {
            const url = new URL(form.elements.youtube.value);
            if (url.protocol === 'https:' && ['youtu.be','youtube.com','www.youtube.com','m.youtube.com'].includes(url.hostname) && !url.username && !url.password) {
                link.href = url.href;
                link.hidden = false;
            }
        } catch (_) {}
    }
    form.addEventListener('input', updatePreview);
    updatePreview();
    let urls = [];
    files.onchange = () => {
        preview.replaceChildren();
        urls.forEach(url => URL.revokeObjectURL(url));
        urls = [];
        for (const file of files.files) {
            const el = document.createElement(file.type.startsWith('video/') ? 'video' : 'img');
            if (el.tagName === 'VIDEO') { el.controls = true; el.preload = 'metadata'; }
            else el.alt = file.name;
            el.src = URL.createObjectURL(file);
            urls.push(el.src);
            preview.append(el);
        }
    };
    form.onsubmit = event => {
        event.preventDefault();
        if (save.disabled) return;
        const xhr = new XMLHttpRequest(), data = new FormData(form);
        data.set('file_count', String(files.files.length));
        xhr.open('POST', 'dashboard_notices.php');
        xhr.setRequestHeader('X-PJMC-Request','draft');
        xhr.responseType = 'json';
        save.disabled = true; progress.hidden = false; progress.value = 0;
        feed.textContent = 'ड्राफ्ट सेव हो रहा है…';
        xhr.upload.onprogress = e => { if(e.lengthComputable) progress.value = 100*e.loaded/e.total; };
        const fail = msg => {
            save.disabled = false; progress.hidden = true; feed.textContent = msg;
            feed.scrollIntoView({block:'center'});
        };
        xhr.onload = () => {
            if (xhr.status === 200 && xhr.response && xhr.response.saved) location.replace('dashboard_notices.php');
            else fail((xhr.response && xhr.response.error) || 'सेव की पुष्टि नहीं मिली। लॉगिन और अपलोड सीमा जाँचें।');
        };
        xhr.onerror = () => fail('कनेक्शन टूट गया। दोबारा भेजने से पहले ड्राफ्ट सूची जाँचें।');
        xhr.send(data);
    };
    const manager = byId('manage-set');
    if (!manager) return;
    const list = byId('manage-list');
    function arrows() {
        Array.from(list.children).forEach((row,i) => {
            row.querySelector('[data-step="-1"]').disabled = i===0;
            row.querySelector('[data-step="1"]').disabled = i===list.children.length-1;
        });
    }
    list.onclick = e => {
        const b=e.target.closest('[data-step]');
        if (!b) return;
        const row=b.closest('article');
        if(b.dataset.step==='-1' && row.previousElementSibling) list.insertBefore(row,row.previousElementSibling);
        if(b.dataset.step==='1' && row.nextElementSibling) list.insertBefore(row.nextElementSibling,row);
        arrows();
    };
    function proposedSet(all) {
        const items = Array.from(list.children, row => {
            const item = {id:row.dataset.noticeId};
            row.querySelectorAll('[data-key]').forEach(el => item[el.dataset.key]=el.value);
            if (all && item.status==='draft') item.status='published';
            return item;
        });
        return JSON.stringify(items);
    }
    manager.onsubmit = e => {
        manager.elements.notice_set.value=proposedSet(e.submitter && e.submitter.value==='publish');
    };
    const dialog=byId('set-dialog'), frameHost=byId('set-frame');
    byId('preview-set').onclick=()=>{
        const frame=document.createElement('iframe');
        frame.name='pjmc_notice_set_preview';frame.title='विद्यार्थी नोटिस स्लाइड';frame.allowFullscreen=true;
        frameHost.replaceChildren(frame);
        dialog.showModal();
        const request=document.createElement('form');
        request.hidden=true;request.method='post';request.target=frame.name;
        request.action='dashboard_notices.php?student_preview=1';
        const fields={token:manager.elements.token.value,version:manager.elements.version.value,notice_set:proposedSet(true)};
        for(const [name,value] of Object.entries(fields)){
            const input=document.createElement('input');input.type='hidden';input.name=name;input.value=value;request.append(input);
        }
        document.body.append(request);request.submit();request.remove();
    };
    byId('close-set').onclick=()=>dialog.close();
    dialog.addEventListener('close',()=>frameHost.replaceChildren());
    window.addEventListener('message',event=>{
        const frame=frameHost.querySelector('iframe');
        if(dialog.open && frame && event.origin===location.origin && event.source===frame.contentWindow && event.data==='pj-notice-preview-close')dialog.close();
    });
    arrows();
})();
</script></body></html>
