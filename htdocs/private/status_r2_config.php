<?php

declare(strict_types=1);

/*
 * PJMC Status System
 * Cloudflare R2 Configuration
 */

if (!defined('PJMC_STATUS_R2_INTERNAL')) {
    http_response_code(403);
    exit;
}

return [

    'account_id' => 'YOUR_ACCOUNT_ID',

    'access_key_id' => 'YOUR_ACCESS_KEY_ID',

    'secret_access_key' => 'YOUR_SECRET_ACCESS_KEY',

    'bucket' => 'pjmc-status-media',

    'region' => 'auto'

];