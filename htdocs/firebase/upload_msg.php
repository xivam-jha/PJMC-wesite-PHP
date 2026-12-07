<?php
/* PJMC MESSAGE MEDIA UPLOAD - InfinityFree hosting */
error_reporting(E_ALL);
ini_set('display_errors','0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function fail_json(string $message, int $code=400): void {
    http_response_code($code);
    echo json_encode(['success'=>false,'message'=>$message], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail_json('POST request required.',405);

// Both chat pages post to this endpoint. Choose the originating chat's login
// when the browser has a student session and an admin session simultaneously.
$studentSession = 'PJMC_STUDENT_SESSION';
$adminSession = (string) ini_get('session.name');
$sourcePage = basename((string)parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_PATH));
$roleHint = $_POST['role'] ?? '';
if ($sourcePage === 'firebase_msg.php') $roleHint = 'student';
if ($sourcePage === 'firebase_admin_msg.php') $roleHint = 'admin';
$candidates = ['student' => $studentSession, 'admin' => $adminSession];
if (is_string($roleHint) && isset($candidates[$roleHint])) {
    $candidates = [$roleHint => $candidates[$roleHint]];
}

$actorType = '';
$actorId = '';
$activeName = session_status() === PHP_SESSION_ACTIVE ? session_name() : null;
$activeData = $activeName !== null ? $_SESSION : [];
if ($activeName !== null) session_write_close();

foreach ($candidates as $role => $name) {
    $field = $role . '_id';
    // An auto-started portal session may already hold the authenticated user.
    if ($activeName !== null && ($activeName === $name || $role === 'student') && !empty($activeData[$field])) {
        $id = $activeData[$field];
    } else {
        $cookie = $_COOKIE[$name] ?? null;
        if (!is_string($cookie) || !preg_match('/^[A-Za-z0-9,-]{1,256}$/D', $cookie)) continue;
        session_name($name);
        session_id($cookie);
        if (!session_start(['use_only_cookies' => 1, 'use_strict_mode' => 1, 'use_trans_sid' => 0])) continue;
        $id = $_SESSION[$field] ?? null;
        session_write_close();
    }
    if ((!is_string($id) && !is_int($id)) || (string)$id === '' || (string)$id === '0') continue;
    if ($actorType !== '') {
        fail_json('छात्र या एडमिन की चैट दोबारा खोलकर अपलोड करें।',401);
    }
    $actorType = $role;
    $actorId = (string)$id;
}
if ($actorType === '') {
    fail_json('लॉगिन सत्र नहीं मिला। डैशबोर्ड से चैट दोबारा खोलें।',401);
}
if (!isset($_FILES['file']) || !is_array($_FILES['file'])) fail_json('File missing.');

$file=$_FILES['file'];
if (($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) {
    $map=[
        UPLOAD_ERR_INI_SIZE=>'File server limit से बड़ी है।',
        UPLOAD_ERR_FORM_SIZE=>'File बहुत बड़ी है।',
        UPLOAD_ERR_PARTIAL=>'Upload अधूरा रहा।',
        UPLOAD_ERR_NO_FILE=>'कोई file नहीं मिली।',
        UPLOAD_ERR_NO_TMP_DIR=>'Temporary folder नहीं मिला।',
        UPLOAD_ERR_CANT_WRITE=>'File save नहीं हो सकी।',
        UPLOAD_ERR_EXTENSION=>'Server ने upload रोक दिया।'
    ];
    fail_json($map[$file['error']]??'File upload failed.');
}
$size=(int)($file['size']??0);
if($size<=0) fail_json('Empty file.');
if($size>30*1024*1024) fail_json('File अधिकतम 30 MB हो सकती है।');

$tmp=(string)($file['tmp_name']??'');
if(!is_uploaded_file($tmp)) fail_json('Invalid upload.');

$finfo=new finfo(FILEINFO_MIME_TYPE);
$mime=(string)($finfo->file($tmp)?:'');
$original=(string)($file['name']??'file');

$allowed=[
 'image/jpeg'=>['jpg','image'],'image/png'=>['png','image'],'image/webp'=>['webp','image'],
 'image/gif'=>['gif','gif'],'video/mp4'=>['mp4','video'],'video/webm'=>['webm','video'],
 'video/quicktime'=>['mov','video'],'application/pdf'=>['pdf','document'],
 'text/plain'=>['txt','document'],'application/zip'=>['zip','document'],
 'application/msword'=>['doc','document'],
 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'=>['docx','document'],
 'application/vnd.ms-excel'=>['xls','document'],
 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'=>['xlsx','document'],
 'application/vnd.ms-powerpoint'=>['ppt','document'],
 'application/vnd.openxmlformats-officedocument.presentationml.presentation'=>['pptx','document'],
 'audio/mpeg'=>['mp3','audio'],'audio/wav'=>['wav','audio'],'audio/x-wav'=>['wav','audio'],
 'audio/ogg'=>['ogg','audio'],'audio/mp4'=>['m4a','audio'],'audio/x-m4a'=>['m4a','audio'],'audio/aac'=>['aac','audio'],'audio/webm'=>['webm','audio']
];
if(!isset($allowed[$mime])) fail_json('यह file type supported नहीं है।');
[$ext,$kind]=$allowed[$mime];

$sub=gmdate('Y/m');
$folder=dirname(__DIR__).'/uploads/messages/'.$actorType.'_'.$actorId.'/'.$sub;
if(!is_dir($folder) && !mkdir($folder,0755,true)) fail_json('Upload folder create नहीं हो सका।',500);

$name=bin2hex(random_bytes(10)).'.'.$ext;
$target=$folder.'/'.$name;
if(!move_uploaded_file($tmp,$target)) fail_json('File server पर save नहीं हुई।',500);

$scheme=(!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off')?'https':'http';
$host=(string)($_SERVER['HTTP_HOST']??'');
if($host==='') fail_json('Host unavailable.',500);

$url=$scheme.'://'.$host.'/uploads/messages/'.$actorType.'_'.$actorId.'/'.$sub.'/'.$name;
$origSafe=mb_substr(basename($original),0,180);

echo json_encode([
 'success'=>true,'url'=>$url,
 'path'=>'uploads/messages/'.$actorType.'_'.$actorId.'/'.$sub.'/'.$name,
 'name'=>$origSafe,'size'=>$size,'mime'=>$mime,'kind'=>$kind
],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
