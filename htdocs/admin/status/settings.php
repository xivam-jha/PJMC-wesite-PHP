<?php
declare(strict_types=1);

defined('PJ3') || exit;

$credentialsFile =
    dirname(__DIR__, 2) . '/pj3_private/credentials.php';

if (!is_file($credentialsFile) ||
    !is_readable($credentialsFile)) {
    throw new RuntimeException('Credentials unavailable');
}

$credentials = require $credentialsFile;

if (
    !is_array($credentials) ||
    !isset($credentials['service'], $credentials['fcm_key']) ||
    !is_string($credentials['service']) ||
    !is_string($credentials['fcm_key']) ||
    trim($credentials['service']) === '' ||
    trim($credentials['fcm_key']) === ''
) {
    throw new RuntimeException('Invalid credentials');
}

return [

    'origin' => 'https://shivamonline.gt.tc',

    'supabase' => 'https://ladqskbpaolfetjyhagv.supabase.co',

    'service' => trim($credentials['service']),

    'video_limit' => 6 * 1024 * 1024,

    'fcm_project' => 'pjmc-student',

    'fcm_email' =>
        'pjmc-status-v3-fcm@pjmc-student.iam.gserviceaccount.com',

    'fcm_key' => trim($credentials['fcm_key']),

];