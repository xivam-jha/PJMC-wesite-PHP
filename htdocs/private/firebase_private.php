<?php

/* PJMC ADMIN ACCEPT strlen file_get_contents  */

if (!defined('PJMC_INTERNAL_ACCESS')) {
    http_response_code(403);
    exit('Access Denied');
}

define('PJMC_FIREBASE_PRIVATE_KEY', <<<'PRIVATE_KEY'
-----BEGIN PRIVATE KEY-----
MIIEvJGM
rkwFG8n21DlRBtkjm1bFKjohXnmD1s8sSOvTPeyMTK/6wBgTdxY7VIEt/cjRP8YE
E6NBV+iZS/+gql74rqGtY4o=
-----END PRIVATE KEY-----
PRIVATE_KEY
);
