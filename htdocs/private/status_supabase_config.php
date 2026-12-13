<?php

declare(strict_types=1);

/*
 * PJMC Status System
 * Supabase Storage Configuration
 */

if (!defined('PJMC_STATUS_SUPABASE_INTERNAL')) {

    http_response_code(403);

    exit;
}

return [

    'project_url' => 'https://mlglemuaujdudruhplmg.supabase.co',

    'publishable_key' => 'sQ_9Rlo-36K',

    'secret_key' => 'sb__WOYxN92o',

    'bucket' => 'pjmc-status-media'

];