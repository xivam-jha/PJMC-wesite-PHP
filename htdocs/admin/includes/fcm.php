<?php

$PJMC_FIREBASE_PROJECT_ID = 'pjmc-student';
$PJMC_FIREBASE_CLIENT_EMAIL = 'firebase-adminsdk-fbsvc@pjmc-student.iam.gserviceaccount.com';
$PJMC_FIREBASE_PRIVATE_KEY = <<<'PRIVATE_KEY'
-----BEGIN PRIVATE KEY-----
MIIEvQIBADANBgkqhkiG9w0BAQEFAASCBKcwggSjAgEAAoIBAQCtSMqRbiA3Xr7X
paHXnKjQ7DhiBzqNcCnaOhPVEYpqRziNoRXfYFlqES+qhbIt/snoB72FUFai9LLa
F8Q0k0IWwrvLLybT3oqR+AREnPu5rOBBylYn2FQzJgh0wAWV6jyhpssBsJWvDVHj
2r6y4Rs2K3X3PNEB2yJuOekyunK0G8t7P/yMt11/psYzJHGMvyTTal8fIaOz0DSE
zt75+yLhrMP70dUd1VLOFWyWZ45ImL5VuT/++kK7H5UJhb2mF2i06H/4Wl1T+VD6
JJEqV8BzgL1UtLki40nkJP0YUcVYn4xOPO5+UxzPFHAVpYQFAi9Qkd/tsHxZjNwY
sdYB0XLRAgMBAAECggEAASJXBJIH4xLjPQA2FaYeZv0nzpDxa7nwZS+wf+pRKYpJ
KwijDvLnjOmbQjKFMLbAYazUy0fEBGWlesbRa35r/iAEyIL4ziXQin1pAj20ilHg
xx901kaMwQeyghicZL97aXuw7BQ4u5RCzSLqMPunEOECkPVggRKLCHWHsqO8otQB
u7XlVHlbwuMozl8c5dFWB/ZeqeSG5/4mysCcarmZp574Rl4uvnn9vHGPK/2AOnxA
yYfsEjdx3T4RDY0DdFQke10xME/3nTHGg37cbC2rHQes+NllYFF5PWKFsFTBYAXW
vvKHeCe6O7Eoe21h2J1ikA9tGgEyMDGuOIooX24MoQKBgQDccACIDr8vsYYB2Y5+
vgL/HeEVzeVYdOv6kRy3uLyVr9bUxwkqqGipyy06gOgXFqLYT5oHVOVKZVvWRmgR
IJSleJf916ciKmnSRrz96FTiIyLZ2qiunIHSIrrUv5TnY3/VZU+S7/Q3EkD+I8JV
mS06Cp498gJ35dAsYVYTiO8EsQKBgQDJPWDtdrt/iQS2dJDToK1kPBrC8zJXsUxG
10rzd2VXnBINSx2SYP34w3epriT0IEDcaskbHQkY5jy5W6OoXQSlw3c7qZ2HPEb3
9JIJLnxMDGFRsBBO4e7+A25ds2BZJb/NHrNw224SNjH5mL5GtM4Gpq5XiIn7HiJF
kvM39PVYIQKBgCweqqyQrwlfsZ+bKJ8LbtQa6dsQW6/prvV2p9XJvs0C5a+uqpIE
JPae+M110X4VhMBgpkaDYmUShmALtXaAG+BGk701tXjsHkP87oSvRJYCTE5oKkzQ
fFdPpi9ArQ/m5UYTwep55lpDaAi1pYa2Ysv0Jhnl30KaF6FaVf0Q8i3xAoGAAr7B
mbuq5xx5YfvJFfn1I47mVo52u1eB0N2S+itAyKcqX+AMcTi9fi08bqYffu0JtXgH
ckU9IIfTgDvNybgrHg/Cip/PtE6QMUW20EVAENGCaljagBj456IoWULfJ5gqO6QV
ko6Lu9fdaqg4wEIrJVAUxMDqEPDiSsysYLEIv8ECgYEA2pjojzhGys75NbsWXZqh
Ocujyq9/UCICFyY9/HqSo/u5DshjewLLWWO7ixNCtH4wYYOIG+aj82F9nj0lxJGM
rkwFG8n21DlRBtkjm1bFKjohXnmD1s8sSOvTPeyMTK/6wBgTdxY7VIEt/cjRP8YE
E6NBV+iZS/+gql74rqGtY4o=
-----END PRIVATE KEY-----
PRIVATE_KEY;

function pjmcB64Url($data){return rtrim(strtr(base64_encode($data), '+/', '-_'),'=');}
function pjmcFirebaseToken(){
    global $PJMC_FIREBASE_CLIENT_EMAIL,$PJMC_FIREBASE_PRIVATE_KEY;
    $uri='https://oauth2.googleapis.com/token'; $now=time();
    $header=pjmcB64Url(json_encode(['alg'=>'RS256','typ'=>'JWT']));
    $claim=pjmcB64Url(json_encode(['iss'=>$PJMC_FIREBASE_CLIENT_EMAIL,'scope'=>'https://www.googleapis.com/auth/firebase.messaging','aud'=>$uri,'iat'=>$now,'exp'=>$now+3600]));
    $unsigned=$header.'.'.$claim;
    $key=str_replace('\n',"\n",$PJMC_FIREBASE_PRIVATE_KEY);
    $res=openssl_pkey_get_private($key); if($res===false) throw new Exception('Firebase private key invalid');
    if(!openssl_sign($unsigned,$sig,$res,OPENSSL_ALGO_SHA256)) throw new Exception('Firebase signature failed');
    $jwt=$unsigned.'.'.pjmcB64Url($sig);
    $ch=curl_init($uri); curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>15,CURLOPT_HTTPHEADER=>['Content-Type: application/x-www-form-urlencoded'],CURLOPT_POSTFIELDS=>http_build_query(['grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer','assertion'=>$jwt])]);
    $body=curl_exec($ch); $code=curl_getinfo($ch,CURLINFO_HTTP_CODE); $err=curl_error($ch); curl_close($ch);
    if($body===false || $code>=400) throw new Exception('Firebase OAuth failed: '.($err?:$body));
    $data=json_decode($body,true); if(empty($data['access_token'])) throw new Exception('Firebase access token missing'); return $data['access_token'];
}
function pjmcSendFcm($token,$title,$message,$icon='fa-bell',$link=''){
    global $PJMC_FIREBASE_PROJECT_ID; $access=pjmcFirebaseToken();
    $payload=['message'=>['token'=>$token,'notification'=>['title'=>$title,'body'=>$message]]];
    $payload['message']['data']=['title'=>(string)$title,'message'=>(string)$message,'icon'=>(string)$icon,'link'=>(string)$link];
    $ch=curl_init('https://fcm.googleapis.com/v1/projects/'.$PJMC_FIREBASE_PROJECT_ID.'/messages:send'); curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>15,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$access,'Content-Type: application/json'],CURLOPT_POSTFIELDS=>json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
    $body=curl_exec($ch); $code=curl_getinfo($ch,CURLINFO_HTTP_CODE); $err=curl_error($ch); curl_close($ch);
    $json=json_decode((string)$body,true); return ['success'=>$code>=200&&$code<300,'invalid_token'=>in_array(($json['error']['details'][0]['errorCode']??''),['UNREGISTERED','INVALID_ARGUMENT'],true),'error'=>$err?:($json['error']['message']??$body)];
}
function sendPjmcPushToStudents(PDO $conn,array $studentIds,$title,$message,$icon='fa-bell',$link=''){
    $studentIds=array_values(array_unique(array_filter(array_map('intval',$studentIds),fn($v)=>$v>0))); if(!$studentIds) return ['sent'=>0,'failed'=>0];
    $marks=implode(',',array_fill(0,count($studentIds),'?')); $q=$conn->prepare("SELECT id,fcm_token FROM students WHERE id IN ($marks) AND fcm_token IS NOT NULL AND TRIM(fcm_token)<>''"); $q->execute($studentIds);
    $sent=0;$failed=0; foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row){ $r=pjmcSendFcm(trim($row['fcm_token']),$title,$message,$icon,$link); if($r['success']){$sent++;}else{$failed++; if($r['invalid_token']){$d=$conn->prepare('UPDATE students SET fcm_token=NULL WHERE id=? LIMIT 1');$d->execute([(int)$row['id']]);} error_log('PJMC FCM student '.(int)$row['id'].': '.$r['error']);} } return ['sent'=>$sent,'failed'=>$failed];
}
