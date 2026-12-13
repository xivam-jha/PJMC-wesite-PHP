<?php
/* PJMC: on-demand, read-only admin analytics. No Firestore or SQL mutations. */
error_reporting(E_ALL);
ini_set('display_errors', '0');
if (session_status() === PHP_SESSION_NONE) session_start();
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
if (empty($_SESSION['admin_id'])) { header('Location: ../login.php'); exit; }
if (empty($_SESSION['pjmc_read_analytics_csrf'])) $_SESSION['pjmc_read_analytics_csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['pjmc_read_analytics_csrf'];
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
if ($isPost && (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf']))) {
    http_response_code(403); exit('Invalid request.');
}
// Do not keep the PHP session locked during Google network requests.
session_write_close();
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/firebase_notification.php';
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
const RA_BATCH = 50;
function raEscape($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function raInt($v): int { return is_scalar($v) && preg_match('/^[0-9]{1,10}$/D', (string)$v) ? (int)$v : 0; }
function raTime($t): string {
    if (!is_string($t) || $t === '') return '—';
    try { return (new DateTimeImmutable($t))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('d M Y, h:i A'); }
    catch (Throwable $e) { return '—'; }
}
function raAudience(): string {
    return 's.id>0 AND (n.student_id IS NULL OR n.student_id=s.id) AND (n.class IS NULL OR FIND_IN_SET(s.class,n.class)>0)';
}
function raNotification(PDO $conn, int $id): ?array {
    $q=$conn->prepare('SELECT n.id,n.title, CASE WHEN n.created_at>=DATE_SUB(NOW(),INTERVAL 5 DAY) AND (n.expires_at IS NULL OR n.expires_at>NOW()) THEN 1 ELSE 0 END AS active FROM notifications n WHERE n.id=? AND n.deleted_at IS NULL');
    $q->execute([$id]); $r=$q->fetch(PDO::FETCH_ASSOC); $q->closeCursor(); return $r ?: null;
}
function raTotal(PDO $conn,int $id): int {
    $q=$conn->prepare('SELECT COUNT(*) FROM notifications n CROSS JOIN students s WHERE n.id=? AND n.deleted_at IS NULL AND '.raAudience());
    $q->execute([$id]); $n=(int)$q->fetchColumn(); $q->closeCursor(); return $n;
}
// Validate response paths and never turn incomplete/malformed lookups into unread.
function raParseDocs(array $raw,array $names): array {
    $expected=array_fill_keys($names,true); $out=[];
    foreach ($raw as $entry) {
        if (!is_array($entry)) throw new RuntimeException('Invalid lookup.');
        if (isset($entry['found']['name'])) { $name=$entry['found']['name']; $doc=$entry['found']; }
        elseif (isset($entry['missing'])) { $name=$entry['missing']; $doc=null; }
        else { continue; }
        if (!is_string($name) || !isset($expected[$name]) || array_key_exists($name,$out)) throw new RuntimeException('Unexpected lookup.');
        $out[$name]=$doc;
    }
    if (count($out)!==count($expected)) throw new RuntimeException('Incomplete lookup.');
    return $out;
}
function raValue(?array $doc,int $id): array {
    if ($doc===null) return ['unknown','—','Firestore document missing'];
    $f=$doc['fields'] ?? [];
    $rawId=$f['id']['integerValue'] ?? null;
    $read=$f['isRead']['booleanValue'] ?? null;
    if (!is_scalar($rawId) || (string)$rawId !== (string)$id || !is_bool($read)) return ['unknown','—','Invalid Firestore data'];
    if (!$read) return ['unread','—','Firestore'];
    $at=raTime($f['readAt']['timestampValue'] ?? null);
    if ($at==='—') return ['unknown','—','Invalid read timestamp'];
    return ['read',$at,'Firestore'];
}
function raBatch(PDO $conn,int $id,int $after,bool $active): array {
    $q=$conn->prepare('SELECT s.id,s.student_name,s.class,o.operation,o.revision,o.applied_revision,UNIX_TIMESTAMP(r.read_at) AS sql_read_unix
        FROM notifications n CROSS JOIN students s
        LEFT JOIN notification_firestore_outbox o ON o.notification_id=n.id AND o.student_id=s.id
        LEFT JOIN notification_reads r ON r.notification_id=n.id AND r.student_id=s.id
        WHERE n.id=? AND n.deleted_at IS NULL AND '.raAudience().' AND s.id>? ORDER BY s.id LIMIT '.(RA_BATCH+1));
    $q->execute([$id,$after]); $rows=$q->fetchAll(PDO::FETCH_ASSOC); $q->closeCursor();
    $more=count($rows)>RA_BATCH; if ($more) array_pop($rows);
    $names=[];
    // No legacy fallback for tracked records: the SQL mirror may be stale.
    if ($active) foreach ($rows as $r) if ($r['operation']==='upsert') $names[]=pjmcFsNotificationName((int)$r['id'],$id);
    $docs=[]; $remoteError=false;
    if ($names) {
        try { $docs=raParseDocs(pjmcFsRequest('POST', ':batchGet', ['documents'=>$names,'mask'=>['fieldPaths'=>['id','isRead','readAt']]]),$names); }
        catch (Throwable $e) { $remoteError=true; error_log('PJMC read analytics lookup failed.'); }
    }
    $counts=['read'=>0,'unread'=>0,'unknown'=>0,'legacy_read'=>0,'legacy_unread'=>0];
    $out=[]; $next=$after;
    foreach ($rows as $r) {
        $sid=(int)$r['id']; $next=$sid;
        if (!$active) {
            $status='unknown'; $at='—'; $source='Expired; live status unavailable';
        } elseif ($r['operation']===null) {
            $status=$r['sql_read_unix']!==null?'legacy_read':'legacy_unread';
            $at=$r['sql_read_unix']!==null?raTime(gmdate('c',(int)$r['sql_read_unix'])):'—';
            $source='SQL only / not tracked';
        } elseif ($r['operation']!=='upsert') {
            $status='unknown'; $at='—'; $source='Removal queued or confirmed';
        } elseif ($remoteError) {
            $status='unknown'; $at='—'; $source='Firestore unavailable';
        } else {
            $name=pjmcFsNotificationName($sid,$id);
            [$status,$at,$source]=raValue($docs[$name] ?? null,$id);
            if ((int)$r['applied_revision']<(int)$r['revision']) $source.=' / content sync pending';
        }
        $counts[$status]++;
        $out[]=['id'=>$sid,'name'=>(string)$r['student_name'],'class'=>(string)$r['class'],'status'=>$status,'at'=>$at,'source'=>$source];
    }
    return ['rows'=>$out,'counts'=>$counts,'next'=>$next,'more'=>$more,'remote_error'=>$remoteError];
}
$id=raInt(($isPost?$_POST:$_GET)['id'] ?? null);
$after=raInt(($isPost?$_POST:$_GET)['after'] ?? null);
try {
    $notification=raNotification($conn,$id);
    if (!$notification) { http_response_code(404); exit('Notification not available. Return to the Admin Notification Panel.'); }
    $total=raTotal($conn,$id);
    $batch=raBatch($conn,$id,$after,(bool)$notification['active']);
    if ($isPost) {
        header('Content-Type: application/json; charset=utf-8');
        // Aggregate verification needs counts only; no student names in the scan response.
        unset($batch['rows']);
        echo json_encode(['ok'=>true,'total'=>$total,'active'=>(bool)$notification['active']]+$batch,JSON_THROW_ON_ERROR); exit;
    }
} catch (Throwable $e) {
    error_log('PJMC read analytics failed.'); http_response_code(500);
    if ($isPost) { header('Content-Type: application/json; charset=utf-8'); echo '{"ok":false}'; }
    else echo 'Read report unavailable. Check database and Firebase configuration.';
    exit;
}
$labels=['read'=>'Read','unread'=>'Unread','unknown'=>'Unverified','legacy_read'=>'SQL only: Read','legacy_unread'=>'SQL only: Unread'];
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>PJMC • Live Read Report</title>
<style>
:root{color-scheme:light dark;--bg:#eef2fa;--card:#fff;--ink:#27354c;--muted:#586a83;--line:#dce4f1;--accent:#526ce5} @media(prefers-color-scheme:dark){:root{--bg:#152034;--card:#24334c;--ink:#eef3ff;--muted:#bfcee5;--line:#40516f;--accent:#8ba6ff}} *{box-sizing:border-box} body{margin:0;background:var(--bg);color:var(--ink);font:15px system-ui,sans-serif} main{max-width:1050px;margin:24px auto;padding:0 16px} section{background:var(--card);border:1px solid var(--line);border-radius:22px;padding:20px;margin:16px 0;box-shadow:0 8px 28px #1223450c} h1{font-size:25px;margin:12px 0 8px} h2{font-size:17px} p{color:var(--muted);line-height:1.6} a{color:var(--accent)} .btn,button{display:inline-block;border:1px solid var(--line);border-radius:12px;padding:10px 15px;background:var(--card);color:var(--accent);font:inherit;text-decoration:none;cursor:pointer;margin:4px 5px 4px 0} button:disabled{opacity:.5;cursor:default} .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:9px} .metric{border:1px solid var(--line);border-radius:14px;padding:12px} .num{display:block;font-size:25px;font-weight:700} .muted{color:var(--muted);font-size:13px} .scroll{overflow:auto} table{border-collapse:collapse;width:100%;min-width:650px} th,td{border-bottom:1px solid var(--line);padding:12px;text-align:left} th{color:var(--muted)} .read{color:#18834e}.unread{color:#b56b21}.unknown{color:var(--muted)} @media(prefers-color-scheme:dark){.read{color:#82dca3}.unread{color:#ffce85}} .pill{font-weight:650} #scanMessage{min-height:1.6em} </style></head><body><main>
<a class="btn" href="index.php">← Notification management</a>
<section><span class="muted">PJMC • ADMIN ANALYTICS</span><h1>Live student read report</h1><p>#<?= $id ?> · <?= raEscape($notification['title']) ?> · <?= $total ?> currently eligible students</p><p>Web and Native read status is verified from Firestore on demand. Read means marked as read, not proof of attention. SQL-only records and unavailable records are counted separately. Current class eligibility is used, not a historical delivery list.</p>
<?php if (!$notification['active']): ?><p>This notification has expired. Live read history may no longer exist.</p><?php endif; ?>
<h2>Current page summary (<?= count($batch['rows']) ?> students)</h2><div class="grid"><?php foreach ($labels as $k=>$label): ?><div class="metric"><span class="num <?= raEscape($k) ?>"><?= $batch['counts'][$k] ?></span><?= raEscape($label) ?></div><?php endforeach; ?></div>
<?php if ($batch['remote_error']): ?><p>Firestore could not be verified. Retry; no failed lookup was treated as unread.</p><?php endif; ?>
<a class="btn" href="?id=<?= $id ?>&amp;after=<?= $after ?>">↻ Refresh this page</a>
<?php if ($notification['active'] && $total>0 && $total<=1000): ?><button type="button" id="scan">Verify all eligible students</button><button type="button" id="stop" disabled>Stop</button><?php endif; ?>
<p id="scanMessage" role="status" aria-live="polite"><?php if ($total>1000): ?>For large audiences, use the paginated report (50 at a time).<?php else: ?>Full verification reads documents in bounded batches only when requested.<?php endif; ?></p><div class="grid" id="scanTotals" hidden style="display:none"><?php foreach ($labels as $k=>$label): ?><div class="metric"><span class="num" data-count="<?= raEscape($k) ?>">0</span><?= raEscape($label) ?></div><?php endforeach; ?></div>
</section><section><h2>Student details</h2><div class="scroll"><table><thead><tr><th>ID</th><th>Student</th><th>Class</th><th>Status</th><th>Read time (IST)</th><th>Source</th></tr></thead><tbody>
<?php foreach ($batch['rows'] as $r): ?><tr><td><?= $r['id'] ?></td><td><?= raEscape($r['name']) ?></td><td><?= raEscape($r['class']) ?></td><td class="pill <?= raEscape($r['status']) ?>"><?= raEscape($labels[$r['status']]) ?></td><td><?= raEscape($r['at']) ?></td><td><?= raEscape($r['source']) ?></td></tr><?php endforeach; ?>
<?php if (!$batch['rows']): ?><tr><td colspan="6">No students on this page.</td></tr><?php endif; ?></tbody></table></div>
<?php if ($after>0): ?><a class="btn" href="?id=<?= $id ?>">First page</a><?php endif; ?><?php if ($batch['more']): ?><a class="btn" href="?id=<?= $id ?>&amp;after=<?= $batch['next'] ?>">Next 50 →</a><?php endif; ?></section></main>
<script>
(()=>{const scan=document.getElementById('scan'),stop=document.getElementById('stop');if(!scan)return;
const msg=document.getElementById('scanMessage'),grid=document.getElementById('scanTotals');let controller=null;
stop.onclick=()=>controller?.abort();
scan.onclick=async()=>{if(controller)return;controller=new AbortController();scan.disabled=true;stop.disabled=false;grid.hidden=false;grid.style.display='grid';
const totals={read:0,unread:0,unknown:0,legacy_read:0,legacy_unread:0};let after=0,seen=0,more=true,changed=false,initialTotal=<?= $total ?>;
const render=()=>Object.keys(totals).forEach(k=>grid.querySelector('[data-count="'+k+'"]').textContent=totals[k]);render();
try{for(let batch=0;batch<20&&more;batch++){
const data=new URLSearchParams({id:<?= json_encode((string)$id) ?>,after:String(after),csrf:<?= json_encode($csrf,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>});
const res=await fetch(location.pathname,{method:'POST',body:data,credentials:'same-origin',cache:'no-store',redirect:'error',signal:controller.signal});if(!res.ok)throw Error('Request failed');const r=await res.json();if(!r.ok||!r.active)throw Error('Report unavailable');
if(r.total!==initialTotal)changed=true;let count=0;for(const k of Object.keys(totals)){const n=r.counts?.[k];if(!Number.isInteger(n)||n<0||n>50)throw Error('Invalid counts');count+=n;}if(count>50||r.more&&(!(r.next>after)||count===0))throw Error('Invalid cursor');
for(const k of Object.keys(totals))totals[k]+=r.counts[k];seen+=count;after=r.next;more=r.more;render();msg.textContent='Checked '+seen+' students…';
}
msg.textContent=more||changed||seen!==initialTotal?'Partial report: '+seen+' checked. Audience may have changed or batch limit reached.':'Verification finished: '+seen+' students checked. Unverified and SQL-only statuses are separate. Counts reflect each batch at its read time.';
}catch(e){msg.textContent='Partial report: '+seen+' checked. '+(controller.signal.aborted?'Stopped.':'Unable to finish. Retry when available.');}finally{controller=null;scan.disabled=false;stop.disabled=true;}};
})();
</script></body></html>
