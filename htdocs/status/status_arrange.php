<?php
declare(strict_types=1);
/* PJMC Status — 18I.3: arrange and pin never-published drafts only. */
error_reporting(E_ALL);
ini_set('display_errors', '0');
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['admin_id'])) { header('Location: ../login.php'); exit; }
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
require_once __DIR__.'/../../config.php';
define('PJMC_STATUS_ORDER_INTERNAL', true);
require_once __DIR__.'/status_ordering.php';
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
function pjaEscape($v): string { return htmlspecialchars((string)$v, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
function pjaRedirect(int $group, string $message, bool $ok): void {
    $_SESSION['pjmc_arrange_flash'] = ['message'=>$message,'ok'=>$ok];
    header('Location: status_arrange.php'.($group > 0 ? '?group_id='.$group : ''), true, 303); exit;
}
function pjaTitle(array $item): string {
    foreach (['title','content','caption'] as $key) {
        $value = trim((string)($item[$key] ?? ''));
        if ($value !== '') {
            $value = preg_replace('/\s+/u',' ',$value) ?? $value;
            if (preg_match('/\A.{1,95}/us',$value,$m)) return $m[0].($m[0] !== $value ? '…' : '');
        }
    }
    return ucfirst((string)$item['status_type']).' Status';
}
try {
    $adminId = pjoPositive($_SESSION['admin_id']);
    $stmt = $conn->prepare('SELECT id FROM admins WHERE id = ? LIMIT 1');
    $stmt->execute([$adminId]); $exists = $stmt->fetchColumn() !== false; $stmt->closeCursor();
    if (!$exists) throw new DomainException('Admin login required.');
} catch (DomainException $e) { http_response_code(403); exit('Admin login required.'); }
catch (Throwable $e) { http_response_code(503); exit('Status ordering unavailable.'); }
if (($_SESSION['pjmc_arrange_admin'] ?? null) !== $adminId || !is_string($_SESSION['pjmc_arrange_csrf'] ?? null)) {
    $_SESSION['pjmc_arrange_admin'] = $adminId;
    $_SESSION['pjmc_arrange_csrf'] = bin2hex(random_bytes(32));
    unset($_SESSION['pjmc_arrange_flash']);
}
$csrf = $_SESSION['pjmc_arrange_csrf'];
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'POST') {
    $token = $_POST['csrf_token'] ?? null;
    if (!is_string($token) || !hash_equals($csrf,$token)) { http_response_code(403); exit('Invalid request.'); }
    $action = $_POST['action'] ?? '';
    if (!in_array($action, ['save_order','save_order_pins'], true)) { http_response_code(400); exit('Invalid action.'); }
    $groupId = 0;
    try {
        $groupId = pjoPositive($_POST['group_id'] ?? null);
        $raw = $_POST['ordered'] ?? null;
        if (!is_string($raw) || strlen($raw) > 32768) throw new DomainException('Invalid draft order.');
        try { $ordered = json_decode($raw, true, 8, JSON_THROW_ON_ERROR); }
        catch (JsonException $e) { throw new DomainException('Invalid draft order.'); }
        if (!is_array($ordered) || !array_is_list($ordered) || !$ordered) throw new DomainException('Invalid draft order.');
        $result = pjmcStatusSaveDraftOrder($conn,$groupId,$adminId,$ordered,$action === 'save_order_pins');
        pjaRedirect($groupId,$result['changed'] > 0 ? 'Draft order saved.' : 'Order unchanged.',true);
    } catch (DomainException $e) { pjaRedirect($groupId,$e->getMessage(),false); }
    catch (Throwable $e) {
        error_log('PJMC Status: draft order save failed.');
        pjaRedirect($groupId,'Unable to save order. Refresh and retry.',false);
    }
}
if ($method !== 'GET') { header('Allow: GET, POST'); http_response_code(405); exit; }
$flash = $_SESSION['pjmc_arrange_flash'] ?? null; unset($_SESSION['pjmc_arrange_flash']);
$groups = []; $items = []; $selected = 0; $error = '';
try {
    $stmt = $conn->query('SELECT id,name,is_active FROM pjmc_status_groups WHERE deleted_at IS NULL ORDER BY is_pinned DESC,sort_order,id');
    $groups = $stmt->fetchAll(PDO::FETCH_ASSOC); $stmt->closeCursor();
    if (isset($_GET['group_id'])) $selected = pjoPositive($_GET['group_id']);
    elseif ($groups) $selected = pjoPositive($groups[0]['id']);
    if ($selected > 0) {
        $snapshot = pjmcStatusDraftOrderSnapshot($conn,$selected);
        $items = $snapshot['items'];
    }
} catch (DomainException $e) { $error = $e->getMessage(); }
catch (Throwable $e) { $error = 'Draft ordering unavailable.'; error_log('PJMC Status: draft order load failed.'); }
$icons = ['text'=>'fa-font','photo'=>'fa-image','video'=>'fa-video'];
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Arrange Status | PJMC</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<link rel="stylesheet" href="../assets/css/admin.css">
<style>
.pja-page{max-width:1100px;margin:12px auto 30px;padding:12px;color:#283952;font-family:"Segoe UI",Arial,sans-serif}.pja-page *{box-sizing:border-box}.pja-shell{background:#eaf0f8;padding:24px;border-radius:26px}.pja-panel{background:#f3f6fc;border:1px solid white;border-radius:21px;box-shadow:7px 7px 18px #cbd5e580,-7px -7px 18px #ffffffb0;padding:20px;margin-bottom:18px}.pja-head,.pja-tools,.pja-actions{display:flex;align-items:center;gap:12px;flex-wrap:wrap}.pja-head{justify-content:space-between}.pja-head h1{font-size:25px;font-weight:750;margin:0}.pja-muted{color:#73829a;font-size:12px}.pja-button,.pja-arrow,.pja-grip{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:10px 14px;border:0;border-radius:12px;background:#e1e9fa;color:#526ed5;font:inherit;font-size:13px;font-weight:650;text-decoration:none;cursor:pointer}.pja-primary{background:#526ed5;color:white}.pja-page button:disabled{opacity:.4;cursor:not-allowed}.pja-select{flex:1 1 200px;min-width:0;padding:12px;border:1px solid #dce5f1;background:#eaf0f8;border-radius:12px;color:inherit}.pja-list{list-style:none;margin:16px 0;padding:0;display:grid;gap:10px}.pja-row{display:flex;align-items:center;gap:12px;padding:12px;border-radius:15px;border:1px solid white;background:#edf2fa;box-shadow:3px 3px 9px #cbd5e550,-3px -3px 9px #fff9}.pja-row.dragging{outline:2px solid #526ed5;background:#e1e9fa}.pja-grip{touch-action:none;cursor:grab;padding:12px 9px;background:transparent;color:#8798b3;user-select:none}.pja-grip:active{cursor:grabbing}.pja-icon{display:grid;place-items:center;background:#e1e9fa;color:#526ed5;width:40px;height:40px;border-radius:12px;flex-shrink:0}.pja-info{min-width:0;flex:1}.pja-info strong{display:block;overflow-wrap:anywhere;font-size:14px}.pja-arrow{width:34px;height:34px;padding:0}.pja-arrows{display:flex;gap:5px;flex-shrink:0}.pja-actions{justify-content:flex-end}.pja-note{padding:12px 14px;border-radius:12px;background:#dff0e9;color:#278f6d;font-size:13px;margin-bottom:14px}.pja-note.warning{background:#f7ebd5;color:#986f2b}.pja-empty{text-align:center;padding:24px;color:#73829a;font-size:13px}.pja-page button:focus-visible,.pja-page a:focus-visible,.pja-select:focus-visible{outline:2px solid #526ed5;outline-offset:3px}@media(max-width:700px){.pja-page{padding:5px}.pja-shell{padding:12px;border-radius:20px}.pja-panel{padding:14px}.pja-row{gap:7px;padding:9px}.pja-head h1{font-size:22px}.pja-icon{width:32px;height:32px}.pja-arrow{width:30px;height:34px}.pja-grip{padding:12px 6px}}@media(prefers-reduced-motion:reduce){.pja-page *{animation:none!important;transition:none!important}}

.pja-pin{flex-shrink:0;color:#8798b3}.pja-pin[aria-pressed="true"]{background:#dbe5ff;color:#526ed5;box-shadow:inset 0 0 0 1px #526ed5}.pja-page [hidden]{display:none!important}.pja-pin-label{color:#526ed5}
</style></head><body>
<?php require __DIR__.'/../includes/sidebar.php'; ?>
<div class="main-content"><?php require __DIR__.'/../includes/topbar.php'; ?>
<main class="pja-page"><div class="pja-shell">
<header class="pja-panel pja-head"><div><h1><i class="fa-solid fa-arrow-down-up-across-line" aria-hidden="true"></i> Arrange Status</h1><span class="pja-muted">Draft order</span></div><a class="pja-button" href="status_manage.php"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Manage Status</a></header>
<?php if (is_array($flash)): ?><div class="pja-note <?= $flash['ok']?'':'warning' ?>" role="status"><?= pjaEscape($flash['message']) ?></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="pja-note warning" role="alert"><?= pjaEscape($error) ?></div><?php endif; ?>
<section class="pja-panel"><form class="pja-tools" method="get" action="status_arrange.php"><label for="pjaCircle">Circle</label><select class="pja-select" id="pjaCircle" name="group_id" <?= !$groups?'disabled':'' ?>><?php foreach ($groups as $group): ?><option value="<?= pjaEscape($group['id']) ?>" <?= (string)$group['id']===(string)$selected?'selected':'' ?>><?= pjaEscape($group['name'].((int)$group['is_active']===1?'':' (Hidden)')) ?></option><?php endforeach; ?></select><button class="pja-button" <?= !$groups?'disabled':'' ?>>Open</button></form>
<?php if (!$error && $items): ?>
<form id="pjaForm" method="post" action="status_arrange.php">
<input type="hidden" name="action" value="save_order_pins"><input type="hidden" name="csrf_token" value="<?= pjaEscape($csrf) ?>"><input type="hidden" name="group_id" value="<?= $selected ?>"><input type="hidden" name="ordered" id="pjaOrdered" value="">
<ol class="pja-list" id="pjaList" aria-label="Draft order">
<?php foreach ($items as $index=>$item): ?>
<li class="pja-row" data-id="<?= pjaEscape($item['id']) ?>" data-revision="<?= pjaEscape($item['revision']) ?>" data-pin="<?= (int)$item['is_pinned'] ?>">
<span class="pja-grip" title="Drag to reorder" aria-hidden="true"><i class="fa-solid fa-grip-vertical"></i></span><span class="pja-icon"><i class="fa-solid <?= $icons[$item['status_type']] ?? 'fa-layer-group' ?>" aria-hidden="true"></i></span>
<div class="pja-info"><strong><?= pjaEscape(pjaTitle($item)) ?></strong><span class="pja-muted pja-position">Position <?= $index+1 ?></span> <span class="pja-muted pja-pin-label" <?= (int)$item['is_pinned']===1?'':'hidden' ?>><i class="fa-solid fa-thumbtack" aria-hidden="true"></i> Pinned</span></div>
<button type="button" class="pja-arrow pja-pin" aria-label="Pin status" aria-pressed="<?= (int)$item['is_pinned']===1?'true':'false' ?>" disabled><i class="fa-solid fa-thumbtack" aria-hidden="true"></i></button><div class="pja-arrows"><button type="button" class="pja-arrow" data-step="-1" aria-label="Move up" disabled><i class="fa-solid fa-chevron-up" aria-hidden="true"></i></button><button type="button" class="pja-arrow" data-step="1" aria-label="Move down" disabled><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></button></div></li>
<?php endforeach; ?></ol>
<div class="pja-actions"><span class="pja-muted" id="pjaState" role="status" aria-live="polite"></span><button type="button" class="pja-button" id="pjaReset" disabled>Reset</button><button type="submit" class="pja-button pja-primary" id="pjaSave" disabled><i class="fa-solid fa-check" aria-hidden="true"></i> Save Order</button></div>
<noscript><p class="pja-muted">Enable JavaScript to rearrange drafts.</p></noscript></form>
<?php elseif (!$error): ?><p class="pja-empty">No editable drafts in this circle.</p><?php endif; ?>
</section></div></main></div>
<script>
(function(){
'use strict';
const list=document.getElementById('pjaList'),form=document.getElementById('pjaForm');
if(!list||!form)return;
const save=document.getElementById('pjaSave'),reset=document.getElementById('pjaReset'),state=document.getElementById('pjaState'),field=document.getElementById('pjaOrdered');
const rows=()=>Array.from(list.children), original=rows();
const originalPins=new Map(original.map(row=>[row,row.dataset.pin]));
let drag=null,submitting=false;
function changed(){return rows().some((row,i)=>row!==original[i]||row.dataset.pin!==originalPins.get(row));}
function refresh(){
 const current=rows();
 current.forEach((row,i)=>{
  row.querySelector('.pja-position').textContent='Position '+(i+1);
  const pinned=row.dataset.pin==='1',pin=row.querySelector('.pja-pin');
  pin.disabled=!!drag||submitting;pin.setAttribute('aria-pressed',String(pinned));
  pin.setAttribute('aria-label',pinned?'Unpin status':'Pin status');pin.title=pinned?'Unpin':'Pin';
  row.querySelector('.pja-pin-label').hidden=!pinned;
  row.querySelector('[data-step="-1"]').disabled=!!drag||submitting||i===0||current[i-1].dataset.pin!==row.dataset.pin;
  row.querySelector('[data-step="1"]').disabled=!!drag||submitting||i===current.length-1||current[i+1].dataset.pin!==row.dataset.pin;
 });
 const dirty=changed();save.disabled=!dirty||!!drag||submitting;reset.disabled=!dirty||!!drag||submitting;
 state.textContent=dirty?'Unsaved changes':'';
}
list.addEventListener('click',e=>{
 const pin=e.target.closest('button.pja-pin');
 if(pin){
  if(pin.disabled||drag||submitting)return;
  const row=pin.closest('.pja-row');
  row.dataset.pin=row.dataset.pin==='1'?'0':'1';
  // Keep pinned rows first. Toggle moves the row to the boundary.
  const firstNormal=rows().find(other=>other!==row&&other.dataset.pin==='0');
  list.insertBefore(row,firstNormal||null);refresh();return;
 }
 const button=e.target.closest('button[data-step]');if(!button||button.disabled||drag||submitting)return;
 const row=button.closest('.pja-row'),current=rows(),i=current.indexOf(row),j=i+Number(button.dataset.step),other=current[j];
 if(!other||other.dataset.pin!==row.dataset.pin)return;
 if(j<i)list.insertBefore(row,other);else list.insertBefore(other,row);refresh();
});
list.addEventListener('pointerdown',e=>{
 const grip=e.target.closest('.pja-grip');if(!grip||drag||submitting||!e.isPrimary||e.button!==0)return;
 const row=grip.closest('.pja-row');
 drag={row,pointer:e.pointerId,grip,before:rows()};row.classList.add('dragging');
 // Capture on the stationary list, not on the row being moved.
 try{list.setPointerCapture(e.pointerId);}catch(err){row.classList.remove('dragging');drag=null;return;}
 e.preventDefault();refresh();
});
list.addEventListener('pointermove',e=>{
 if(!drag||drag.pointer!==e.pointerId)return;
 const hit=document.elementFromPoint(e.clientX,e.clientY),target=hit&&hit.closest('.pja-row'),row=drag.row;
 if(!target||target===row||target.parentNode!==list||target.dataset.pin!==row.dataset.pin)return;
 const rect=target.getBoundingClientRect(),current=rows(),from=current.indexOf(row),to=current.indexOf(target);
 if(from>to&&e.clientY<rect.top+rect.height/2)list.insertBefore(row,target);
 else if(from<to&&e.clientY>rect.top+rect.height/2)list.insertBefore(row,target.nextSibling);
 refresh();
});
function end(e,cancel){if(!drag||drag.pointer!==e.pointerId)return;const d=drag;drag=null;d.row.classList.remove('dragging');if(cancel)d.before.forEach(row=>list.appendChild(row));if(list.hasPointerCapture(e.pointerId))list.releasePointerCapture(e.pointerId);refresh();}
list.addEventListener('pointerup',e=>end(e,false));list.addEventListener('pointercancel',e=>end(e,true));list.addEventListener('lostpointercapture',e=>end(e,true));
reset.addEventListener('click',()=>{if(drag||submitting)return;original.forEach(row=>{row.dataset.pin=originalPins.get(row);list.appendChild(row);});refresh();});
form.addEventListener('submit',e=>{
 if(!changed()||drag||submitting){e.preventDefault();return;}
 field.value=JSON.stringify(rows().map(row=>({id:row.dataset.id,revision:row.dataset.revision,pinned:row.dataset.pin==='1'})));
 submitting=true;refresh();state.textContent='Saving…';
});
window.addEventListener('pageshow',()=>{submitting=false;refresh();});refresh();
})();
</script></body></html>
