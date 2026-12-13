<?php
error_reporting(E_ALL);
ini_set('display_errors',1);
if(session_status()===PHP_SESSION_NONE){ session_start(); }
if(!isset($_SESSION['admin_id'])){ header("Location:../login.php"); exit; }
require_once("../../config.php");

$conn->exec("CREATE TABLE IF NOT EXISTS thermal_receipt_settings (
    id INT NOT NULL PRIMARY KEY,
    logo_width INT NOT NULL DEFAULT 78,
    logo_height INT NOT NULL DEFAULT 78,
    qr_size INT NOT NULL DEFAULT 125,
    signature_width INT NOT NULL DEFAULT 100,
    signature_height INT NOT NULL DEFAULT 55,
    receipt_font_size INT NOT NULL DEFAULT 12,
    receipt_title VARCHAR(100) NOT NULL DEFAULT 'शुल्क रसीद',
    receiver_label VARCHAR(100) NOT NULL DEFAULT 'प्राप्तकर्ता हस्ताक्षर',
    payment_qr_upi_id VARCHAR(255) NOT NULL DEFAULT '',
    payment_qr_name VARCHAR(255) NOT NULL DEFAULT '',
    receipt_footer TEXT NULL,
    show_qr TINYINT(1) NOT NULL DEFAULT 1,
    show_signature TINYINT(1) NOT NULL DEFAULT 1,
    show_collector TINYINT(1) NOT NULL DEFAULT 1,
    show_upi TINYINT(1) NOT NULL DEFAULT 1,
    signature_image VARCHAR(255) NOT NULL DEFAULT '',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$exists=$conn->query("SELECT COUNT(*) FROM thermal_receipt_settings WHERE id=1")->fetchColumn();
if(!$exists){ $conn->exec("INSERT INTO thermal_receipt_settings (id) VALUES (1)"); }

$uploadDir=__DIR__.'/../../uploads/settings';
if(!is_dir($uploadDir)){ @mkdir($uploadDir,0755,true); }

$msg=''; $err='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    try{
        $old=$conn->query("SELECT * FROM thermal_receipt_settings WHERE id=1")->fetch(PDO::FETCH_ASSOC) ?: [];
        $signature=$old['signature_image'] ?? '';
        if(isset($_FILES['signature_image']) && $_FILES['signature_image']['error']!==UPLOAD_ERR_NO_FILE){
            if($_FILES['signature_image']['error']!==UPLOAD_ERR_OK) throw new Exception('हस्ताक्षर PNG अपलोड नहीं हो सका।');
            $ext=strtolower(pathinfo($_FILES['signature_image']['name'],PATHINFO_EXTENSION));
            $mime=(new finfo(FILEINFO_MIME_TYPE))->file($_FILES['signature_image']['tmp_name']);
            if($ext!=='png' || $mime!=='image/png') throw new Exception('Receiver Signature केवल PNG में अपलोड करें।');
            if($_FILES['signature_image']['size']>2*1024*1024) throw new Exception('Signature PNG अधिकतम 2MB हो सकता है।');
            $signature='receiver_signature_'.time().'.png';
            if(!move_uploaded_file($_FILES['signature_image']['tmp_name'],$uploadDir.'/'.$signature)) throw new Exception('Signature file save नहीं हो सकी।');
            if(!empty($old['signature_image']) && $old['signature_image']!==$signature){ @unlink($uploadDir.'/'.$old['signature_image']); }
        }
        if(isset($_POST['remove_signature']) && $_POST['remove_signature']=='1'){
            if(!empty($signature)) @unlink($uploadDir.'/'.$signature);
            $signature='';
        }
        $int=function($key,$default,$min,$max){ $v=(int)($_POST[$key] ?? $default); return max($min,min($max,$v)); };
        $data=[
            $int('logo_width',78,30,180),$int('logo_height',78,30,180),$int('qr_size',125,70,220),
            $int('signature_width',100,40,180),$int('signature_height',55,20,100),$int('receipt_font_size',12,9,18),
            trim($_POST['receipt_title'] ?? 'शुल्क रसीद'),trim($_POST['receiver_label'] ?? 'प्राप्तकर्ता हस्ताक्षर'),
            trim($_POST['payment_qr_upi_id'] ?? ''),trim($_POST['payment_qr_name'] ?? ''),trim($_POST['receipt_footer'] ?? ''),
            isset($_POST['show_qr'])?1:0,isset($_POST['show_signature'])?1:0,isset($_POST['show_collector'])?1:0,isset($_POST['show_upi'])?1:0,$signature
        ];
        $stmt=$conn->prepare("UPDATE thermal_receipt_settings SET logo_width=?,logo_height=?,qr_size=?,signature_width=?,signature_height=?,receipt_font_size=?,receipt_title=?,receiver_label=?,payment_qr_upi_id=?,payment_qr_name=?,receipt_footer=?,show_qr=?,show_signature=?,show_collector=?,show_upi=?,signature_image=? WHERE id=1");
        $stmt->execute($data);
        $msg='Thermal Bill settings सफलतापूर्वक save हो गईं।';
    }catch(Throwable $e){ $err=$e->getMessage(); }
}
$s=$conn->query("SELECT * FROM thermal_receipt_settings WHERE id=1")->fetch(PDO::FETCH_ASSOC);
$base='/uploads/settings/';
?>
<!DOCTYPE html><html lang="hi"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Thermal Bill Settings</title><style>
*{box-sizing:border-box}body{margin:0;background:#f4f6f9;font-family:Arial,sans-serif;color:#17202a}.wrap{max-width:900px;margin:30px auto;padding:0 16px}.card{background:#fff;border-radius:14px;padding:24px;box-shadow:0 4px 18px #00000012}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}.field{display:flex;flex-direction:column;gap:7px}.field.full{grid-column:1/-1}label{font-weight:700}input,textarea{width:100%;padding:11px;border:1px solid #d7dce2;border-radius:8px;font-size:14px}textarea{min-height:90px}.checks{display:flex;flex-wrap:wrap;gap:18px;padding:12px 0}.checks label{font-weight:500}.btn{background:#1565c0;color:#fff;border:0;border-radius:8px;padding:12px 20px;font-weight:700;cursor:pointer}.msg{padding:12px;border-radius:8px;background:#e8f5e9;color:#1b5e20;margin-bottom:16px}.err{padding:12px;border-radius:8px;background:#ffebee;color:#b71c1c;margin-bottom:16px}.preview{max-width:180px;max-height:100px;object-fit:contain;border:1px dashed #aaa;padding:6px}.hint{font-size:12px;color:#667}.top{display:flex;justify-content:space-between;gap:15px;align-items:center;margin-bottom:18px}.back{color:#1565c0;text-decoration:none;font-weight:700}@media(max-width:650px){.grid{grid-template-columns:1fr}.field.full{grid-column:auto}}
</style></head><body><div class="wrap"><div class="top"><h2>🧾 Thermal Bill Control</h2><a class="back" href="index.php">← Fees</a></div><div class="card">
<?php if($msg): ?><div class="msg"><?=htmlspecialchars($msg)?></div><?php endif; ?><?php if($err): ?><div class="err"><?=htmlspecialchars($err)?></div><?php endif; ?>
<form method="post" enctype="multipart/form-data"><div class="grid">
<div class="field"><label>Logo Width (px)</label><input type="number" name="logo_width" value="<?=htmlspecialchars($s['logo_width'])?>"></div>
<div class="field"><label>Logo Height (px)</label><input type="number" name="logo_height" value="<?=htmlspecialchars($s['logo_height'])?>"></div>
<div class="field"><label>Payment QR Size (px)</label><input type="number" name="qr_size" value="<?=htmlspecialchars($s['qr_size'])?>"></div>
<div class="field"><label>Bill Font Size (px)</label><input type="number" name="receipt_font_size" value="<?=htmlspecialchars($s['receipt_font_size'])?>"></div>
<div class="field"><label>Signature Width (px)</label><input type="number" name="signature_width" value="<?=htmlspecialchars($s['signature_width'])?>"></div>
<div class="field"><label>Signature Height (px)</label><input type="number" name="signature_height" value="<?=htmlspecialchars($s['signature_height'])?>"></div>
<div class="field"><label>Bill Title</label><input name="receipt_title" value="<?=htmlspecialchars($s['receipt_title'])?>"></div>
<div class="field"><label>Receiver Label</label><input name="receiver_label" value="<?=htmlspecialchars($s['receiver_label'])?>"></div>
<div class="field"><label>Payment UPI ID</label><input name="payment_qr_upi_id" value="<?=htmlspecialchars($s['payment_qr_upi_id'])?>" placeholder="blank = existing Settings UPI ID"></div>
<div class="field"><label>UPI Account Name</label><input name="payment_qr_name" value="<?=htmlspecialchars($s['payment_qr_name'])?>"></div>
<div class="field full"><label>Receiver Signature PNG</label><input type="file" name="signature_image" accept="image/png"><div class="hint">केवल transparent/background वाला PNG बेहतर रहेगा। अधिकतम 2MB.</div><?php if(!empty($s['signature_image'])): ?><img class="preview" src="<?=$base.htmlspecialchars($s['signature_image'])?>"><label><input type="checkbox" name="remove_signature" value="1"> पुराना signature हटाएँ</label><?php endif; ?></div>
<div class="field full"><label>Thermal Bill Footer</label><textarea name="receipt_footer"><?=htmlspecialchars($s['receipt_footer'])?></textarea></div>
</div><div class="checks"><label><input type="checkbox" name="show_qr" value="1" <?=$s['show_qr']?'checked':''?>> Payment QR दिखाएँ</label><label><input type="checkbox" name="show_signature" value="1" <?=$s['show_signature']?'checked':''?>> Signature दिखाएँ</label><label><input type="checkbox" name="show_collector" value="1" <?=$s['show_collector']?'checked':''?>> Collector दिखाएँ</label><label><input type="checkbox" name="show_upi" value="1" <?=$s['show_upi']?'checked':''?>> UPI ID दिखाएँ</label></div><button class="btn">💾 Save Thermal Bill Settings</button></form></div></div></body></html>
