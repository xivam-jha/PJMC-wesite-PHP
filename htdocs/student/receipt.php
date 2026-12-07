<?php
error_reporting(E_ALL);
ini_set('display_errors',1);
if(session_status()===PHP_SESSION_NONE){
    session_name('PJMC_STUDENT_SESSION');
    session_start();
}
if(!isset($_SESSION['student_id'])){ header("../login.php"); exit; }
require_once("../../config.php");

if(!isset($_GET['id']) || empty($_GET['id'])) die("Invalid Receipt ID");
$id=(int)$_GET['id'];
$studentId=(int)$_SESSION['student_id'];
if($id<=0 || $studentId<=0) die("Invalid Receipt ID");

/* =========================
   BASIC SETTINGS
========================= */
$setting=[];
$stmtSetting=$conn->query("SELECT * FROM settings LIMIT 1");
if($stmtSetting && $stmtSetting->rowCount()>0) $setting=$stmtSetting->fetch(PDO::FETCH_ASSOC);
$defaults=[
 'coaching_name'=>'','tagline'=>'','address'=>'','mobile'=>'','email'=>'','website'=>'','principal_name'=>'',
 'collector_name'=>'','collector_mobile'=>'','upi_id'=>'','receipt_footer'=>'','receipt_prefix'=>'PJMC','currency'=>'Rs.'
];
foreach($defaults as $k=>$v) $setting[$k]=$setting[$k] ?? $v;
if(trim($setting['currency'])==='') $setting['currency']='Rs.';

/* =========================
   THERMAL SETTINGS
   Table is created automatically so no manual DB work is needed.
========================= */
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
if(!(int)$conn->query("SELECT COUNT(*) FROM thermal_receipt_settings WHERE id=1")->fetchColumn()) $conn->exec("INSERT INTO thermal_receipt_settings (id) VALUES (1)");
$thermal=$conn->query("SELECT * FROM thermal_receipt_settings WHERE id=1")->fetch(PDO::FETCH_ASSOC) ?: [];

$thermalDefaults=[
 'logo_width'=>78,'logo_height'=>78,'qr_size'=>125,'signature_width'=>100,'signature_height'=>55,'receipt_font_size'=>12,
 'receipt_title'=>'शुल्क रसीद','receiver_label'=>'प्राप्तकर्ता हस्ताक्षर','payment_qr_upi_id'=>'','payment_qr_name'=>'','receipt_footer'=>'',
 'show_qr'=>1,'show_signature'=>1,'show_collector'=>1,'show_upi'=>1,'signature_image'=>''
];
foreach($thermalDefaults as $k=>$v) $thermal[$k]=$thermal[$k] ?? $v;

/* =========================
   LOGO
========================= */
$logo="../../assets/images/logo.png";
if(!empty($setting['logo'])){
    $tmp="../../uploads/settings/".$setting['logo'];
    if(file_exists($tmp)) $logo=$tmp;
}

/* =========================
   RECEIPT DATA
========================= */
$sql="SELECT fees.*, students.student_name, students.father_name, students.admission_no,
 students.class, students.section, students.roll_no, students.mobile
 FROM fees INNER JOIN students ON students.id=fees.student_id
 WHERE fees.id=? AND fees.student_id=? AND COALESCE(fees.is_deleted,0)=0 LIMIT 1";
$stmt=$conn->prepare($sql); $stmt->execute([$id,$studentId]);
if($stmt->rowCount()==0) die("Receipt Not Found");
$row=$stmt->fetch(PDO::FETCH_ASSOC);
foreach($row as $k=>$v) if($v===NULL) $row[$k]='';
$row['amount']=(float)$row['amount'];
$row['paid_amount']=(float)$row['paid_amount'];
$row['balance_after']=(float)($row['balance_after'] ?? 0);
$row['advance_after']=(float)($row['advance_after'] ?? 0);
$row['discount']=(float)($row['discount'] ?? 0);

$classText=trim($row['class']);
if(!empty($row['section'])) $classText.=" - ".$row['section'];

/* =========================
   PREVIOUS PAYMENT
   Finds the payment immediately before this receipt.
========================= */
$currentDate=!empty($row['payment_date']) ? $row['payment_date'] : $row['entry_date'];
$currentTime=!empty($row['payment_time']) ? $row['payment_time'] : ($row['entry_time'] ?: '00:00:00');
$previous=[];
try{
    $ps=$conn->prepare("SELECT id,paid_amount,balance_after,payment_date,entry_date,payment_time,entry_time
        FROM fees
        WHERE student_id=? AND transaction_type='payment' AND COALESCE(is_deleted,0)=0 AND id<>?
          AND CONCAT(COALESCE(NULLIF(payment_date,'0000-00-00'),entry_date),' ',COALESCE(NULLIF(payment_time,''),NULLIF(entry_time,''),'00:00:00')) < ?
        ORDER BY CONCAT(COALESCE(NULLIF(payment_date,'0000-00-00'),entry_date),' ',COALESCE(NULLIF(payment_time,''),NULLIF(entry_time,''),'00:00:00')) DESC, id DESC
        LIMIT 1");
    $ps->execute([$row['student_id'],$id,$currentDate.' '.$currentTime]);
    $previous=$ps->fetch(PDO::FETCH_ASSOC) ?: [];
}catch(Throwable $e){ $previous=[]; }
$previousAmount=!empty($previous) ? (float)($previous['paid_amount'] ?? 0) : null;
$previousBalance=!empty($previous) ? (float)($previous['balance_after'] ?? 0) : null;
$previousDate=!empty($previous) ? ($previous['payment_date'] ?: $previous['entry_date']) : '';

/* =========================
   HINDI HELPERS
========================= */
$esc=function($v){ return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8'); };
$monthMap=[
 'january'=>'जनवरी','february'=>'फरवरी','march'=>'मार्च','april'=>'अप्रैल','may'=>'मई','june'=>'जून',
 'july'=>'जुलाई','august'=>'अगस्त','september'=>'सितंबर','october'=>'अक्टूबर','november'=>'नवंबर','december'=>'दिसंबर',
 'जनवरी'=>'जनवरी','फरवरी'=>'फरवरी','मार्च'=>'मार्च','अप्रैल'=>'अप्रैल','मई'=>'मई','जून'=>'जून','जुलाई'=>'जुलाई','अगस्त'=>'अगस्त','सितंबर'=>'सितंबर','अक्टूबर'=>'अक्टूबर','नवंबर'=>'नवंबर','दिसंबर'=>'दिसंबर'
];
$rawMonth=trim((string)($row['month'] ?? ''));
$rawYear=trim((string)($row['year'] ?? ''));
$monthText=$monthMap[strtolower($rawMonth)] ?? $rawMonth;
if($monthText===''){
    $fallbackDate=!empty($row['payment_date']) ? $row['payment_date'] : ($row['entry_date'] ?? date('Y-m-d'));
    $fallbackMonth=strtolower(date('F', strtotime($fallbackDate)));
    $monthText=$monthMap[$fallbackMonth] ?? date('F', strtotime($fallbackDate));
}
if($rawYear!=='') $monthText.=' - '.$rawYear;
$rawFeeType=trim((string)($row['fee_type'] ?? ''));
$feeTypeMap=['monthly fee'=>'मासिक शुल्क','monthly'=>'मासिक शुल्क','admission fee'=>'प्रवेश शुल्क','admission'=>'प्रवेश शुल्क','exam fee'=>'परीक्षा शुल्क','annual fee'=>'वार्षिक शुल्क','transport fee'=>'परिवहन शुल्क','other'=>'अन्य शुल्क'];
$feeTypeText=$feeTypeMap[strtolower($rawFeeType)] ?? ($rawFeeType!=='' ? $rawFeeType : 'मासिक शुल्क');
$modeMap=['cash'=>'नकद','upi'=>'यूपीआई','online'=>'ऑनलाइन','bank'=>'बैंक','bank transfer'=>'बैंक हस्तांतरण','card'=>'कार्ड','cheque'=>'चेक','check'=>'चेक'];
$modeText=$modeMap[strtolower(trim((string)$row['payment_mode']))] ?? (string)$row['payment_mode'];
$status=strtolower(trim((string)$row['status']));
$statusText=($row['transaction_type']==='payment' && $status==='active')?'भुगतान सफल':(($status==='partial')?'आंशिक भुगतान':'बकाया');
$fmt=function($n) use ($setting){ return htmlspecialchars($setting['currency']).' '.number_format((float)$n,2); };

/* =========================
   PAYMENT QR
========================= */
$paymentUpi=trim((string)$thermal['payment_qr_upi_id']);
if($paymentUpi==='') $paymentUpi=trim((string)$setting['upi_id']);
$upiName=trim((string)$thermal['payment_qr_name']);
if($upiName==='') $upiName=trim((string)$setting['coaching_name']);
$upiAmount=max(0,(float)$row['paid_amount']);
$upiUrl=''; $paymentQr='';
if($paymentUpi!==''){
    $upiUrl='upi://pay?pa='.rawurlencode($paymentUpi).'&pn='.rawurlencode($upiName).'&am='.rawurlencode(number_format($upiAmount,2,'.','')).'&cu=INR';
    $paymentQr='https://api.qrserver.com/v1/create-qr-code/?size='.((int)$thermal['qr_size']).'x'.((int)$thermal['qr_size']).'&data='.rawurlencode($upiUrl);
}

$signature='../../uploads/settings/'.($thermal['signature_image'] ?? '');
$hasSignature=!empty($thermal['signature_image']) && file_exists($signature);
$footer=(string)$thermal['receipt_footer'];
if(trim($footer)==='') $footer=(string)$setting['receipt_footer'];
?>
<!DOCTYPE html>
<html lang="hi"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=$esc($thermal['receipt_title'])?></title>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<style>
*{margin:0;padding:0;box-sizing:border-box;font-family:'Noto Sans Devanagari','Nirmala UI','Mangal',Arial,sans-serif}
body{background:#ececec;padding:20px}.receipt{width:58mm;margin:auto;background:#fff;padding:8px;color:#000;font-size:<?=$esc($thermal['receipt_font_size'])?>px;line-height:18px}.center{text-align:center}
.logo{width:<?=$esc($thermal['logo_width'])?>px;height:<?=$esc($thermal['logo_height'])?>px;border-radius:50%;object-fit:cover;margin-bottom:5px}.school{font-size:18px;font-weight:700;line-height:22px}.tagline{font-size:11px;margin-top:2px}.address{font-size:11px;margin-top:2px;white-space:pre-line}.mobile{font-size:11px;margin-top:2px}.title{font-size:15px;font-weight:bold;text-align:center;margin:5px 0}
hr{border:none;border-top:1px dashed #000;margin:6px 0}table{width:100%;border-collapse:collapse;font-size:inherit}table td{padding:3px 0;vertical-align:top}.label{font-weight:bold;width:47%}.value{text-align:right;word-break:break-word}.amount{font-size:16px;font-weight:bold;text-align:center;margin:8px 0}.qr{width:<?=$esc($thermal['qr_size'])?>px;height:<?=$esc($thermal['qr_size'])?>px;margin-top:5px;object-fit:contain}.signature{width:<?=$esc($thermal['signature_width'])?>px;height:<?=$esc($thermal['signature_height'])?>px;object-fit:contain;display:block;margin:0 auto 2px}.footer{margin-top:8px;font-size:11px;text-align:center;line-height:16px;white-space:pre-line}.no-print{text-align:center;margin-top:20px}.no-print button{padding:10px 16px;margin:5px;border:none;border-radius:6px;cursor:pointer;color:#fff;font-size:14px}.download-btn{background:#1565c0}.print-btn{background:#28a745}@media print{body{background:#fff;padding:0}.no-print{display:none!important}.receipt{margin:0 auto;box-shadow:none}}
</style></head><body>
<div id="receipt" class="receipt">
<div class="center">
<img src="<?=$esc($logo)?>" class="logo" alt="Logo">
<div class="school"><?=$esc($setting['coaching_name'])?></div>
<?php if(!empty($setting['tagline'])):?><div class="tagline"><?=$esc($setting['tagline'])?></div><?php endif; ?>
<?php if(!empty($setting['address'])):?><div class="address"><?=nl2br($esc($setting['address']))?></div><?php endif; ?>
<?php if(!empty($setting['mobile'])):?><div class="mobile">मोबाइल : <?=$esc($setting['mobile'])?></div><?php endif; ?>
<hr><div class="title"><?=$esc($thermal['receipt_title'])?></div><hr>
</div>

<table>
<tr><td class="label">रसीद संख्या</td><td class="value"><?=$esc($row['receipt_no'])?></td></tr>
<tr><td class="label">भुगतान तिथि</td><td class="value"><?=date('d/m/Y',strtotime($row['payment_date'] ?: $row['entry_date']))?></td></tr>
<tr><td class="label">विद्यार्थी</td><td class="value"><?=$esc($row['student_name'])?></td></tr>
<tr><td class="label">पिता का नाम</td><td class="value"><?=$esc($row['father_name'])?></td></tr>
<tr><td class="label">प्रवेश संख्या</td><td class="value"><?=$esc($row['admission_no'])?></td></tr>
<tr><td class="label">कक्षा</td><td class="value"><?=$esc($classText)?></td></tr>
<tr><td class="label">रोल नंबर</td><td class="value"><?=!empty($row['roll_no'])?$esc($row['roll_no']):'-'?></td></tr>
</table><hr>

<table>
<tr><td class="label">शुल्क प्रकार</td><td class="value"><?=$esc($feeTypeText)?></td></tr>
<tr><td class="label">फीस महीना</td><td class="value"><?=$monthText?></td></tr>
<tr><td class="label">कुल शुल्क</td><td class="value"><?=$fmt($row['amount'])?></td></tr>
<tr><td class="label">अभी का भुगतान</td><td class="value"><b><?=$fmt($row['paid_amount'])?></b></td></tr>
<?php if(!empty($previous)): ?>
<tr><td class="label">अंतिम भुगतान</td><td class="value"><?=$fmt($previousAmount)?></td></tr>
<tr><td class="label">अंतिम भुगतान तिथि</td><td class="value"><?=date('d/m/Y',strtotime($previousDate))?></td></tr>
<tr><td class="label">अंतिम भुगतान के बाद शेष</td><td class="value"><?=$fmt($previousBalance)?></td></tr>
<?php else: ?>
<tr><td class="label">अंतिम भुगतान</td><td class="value">पहला भुगतान</td></tr>
<?php endif; ?>
<tr><td class="label">भुगतान के बाद बकाया</td><td class="value"><b><?=$fmt($row['balance_after'])?></b></td></tr>
<tr><td class="label">छूट</td><td class="value"><?=$fmt($row['discount'])?></td></tr>
<tr><td class="label">भुगतान माध्यम</td><td class="value"><?=$esc($modeText)?></td></tr>
<tr><td class="label">स्थिति</td><td class="value"><b><?=$esc($statusText)?></b></td></tr>
<?php if(!empty($row['remarks'])):?><tr><td class="label">टिप्पणी</td><td class="value"><?=nl2br($esc($row['remarks']))?></td></tr><?php endif; ?>
</table><hr>

<div class="amount">जमा राशि : <?=$fmt($row['paid_amount'])?></div><hr>

<?php if($thermal['show_qr'] && $paymentQr!==''): ?>
<div class="center">
<div style="font-weight:700;font-size:12px">भुगतान के लिए QR स्कैन करें</div>
<img src="<?=$esc($paymentQr)?>" class="qr" alt="Payment QR">
<?php if($paymentUpi!==''): ?><div style="font-size:10px;margin-top:3px">UPI : <?=$esc($paymentUpi)?></div><?php endif; ?>
</div><hr>
<?php endif; ?>

<?php if($thermal['show_collector'] && (!empty($setting['collector_name']) || !empty($setting['collector_mobile']) || ($thermal['show_upi'] && !empty($paymentUpi)))): ?>
<table>
<?php if(!empty($setting['collector_name'])):?><tr><td class="label">संग्रहकर्ता</td><td class="value"><?=$esc($setting['collector_name'])?></td></tr><?php endif; ?>
<?php if(!empty($setting['collector_mobile'])):?><tr><td class="label">मोबाइल</td><td class="value"><?=$esc($setting['collector_mobile'])?></td></tr><?php endif; ?>
<?php if($thermal['show_upi'] && !empty($paymentUpi)): ?><tr><td class="label">यूपीआई आईडी</td><td class="value"><?=$esc($paymentUpi)?></td></tr><?php endif; ?>
</table><hr>
<?php endif; ?>

<?php if($thermal['show_signature'] && $hasSignature): ?>
<div class="center"><img src="<?=$esc($signature)?>" class="signature" alt="Receiver Signature"><div style="font-weight:700;font-size:11px"><?=$esc($thermal['receiver_label'])?></div></div><hr>
<?php endif; ?>

<?php if(trim($footer)!==''): ?><div class="footer"><?=nl2br($esc($footer))?></div><?php endif; ?>
<?php if(!empty($setting['website'])):?><div class="footer"><?=$esc($setting['website'])?></div><?php endif; ?>
<div class="footer"><b>धन्यवाद!</b><br>पुनः पधारें</div>
</div>
<div class="no-print"><button class="download-btn" onclick="downloadPNG()">📥 PNG डाउनलोड करें</button><button class="print-btn" onclick="window.print()">🖨 प्रिंट करें</button></div>
<script>
function downloadPNG(){
 const buttons=document.querySelector('.no-print'); if(buttons)buttons.style.display='none';
 html2canvas(document.getElementById('receipt'),{scale:4,backgroundColor:'#fff',useCORS:true,allowTaint:false}).then(function(canvas){
  if(buttons)buttons.style.display='block'; const link=document.createElement('a'); link.download='Receipt_<?=htmlspecialchars($row['receipt_no'],ENT_QUOTES,'UTF-8')?>.png'; link.href=canvas.toDataURL('image/png'); link.click();
 }).catch(function(){if(buttons)buttons.style.display='block';alert('PNG बनाने में समस्या हुई।');});
}
</script></body></html>
