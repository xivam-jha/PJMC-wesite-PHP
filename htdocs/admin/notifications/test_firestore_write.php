
<?php

error_reporting(E_ALL);
ini_set('display_errors', '0');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['admin_id'])) {
    http_response_code(403);
    exit('Admin login required.');
}

require_once __DIR__ . '/firebase_notification.php';

if (empty($_SESSION['firestore_test_csrf'])) {
    $_SESSION['firestore_test_csrf'] =
        bin2hex(random_bytes(32));
}

// ==========================================
// SHOW TEST BUTTON
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'GET') {

    $csrf = htmlspecialchars(
        $_SESSION['firestore_test_csrf'],
        ENT_QUOTES,
        'UTF-8'
    );

    echo '<html><head>
    <meta name="viewport"
    content="width=device-width, initial-scale=1">
    <title>PJMC Firestore Test</title>
    </head>

    <body style="font-family:Arial;
    background:#e8ecf1;padding:25px;text-align:center">

    <h2>PJMC Firestore Connection Test</h2>

    <p>Project: pjmc-live-chat</p>

    <form method="POST">

    <input type="hidden" name="csrf"
    value="' . $csrf . '">

    <button type="submit"
    style="background:#536fe0;color:white;
    padding:16px 25px;border:0;border-radius:15px;
    font-size:16px;cursor:pointer">

    Run Firestore Write Test

    </button>

    </form></body></html>';

    exit;
}

// ==========================================
// SECURITY CHECK
// ==========================================

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (
    $_SERVER['REQUEST_METHOD'] !== 'POST' ||
    !hash_equals(
        $_SESSION['firestore_test_csrf'],
        (string)($_POST['csrf'] ?? '')
    )
) {
    http_response_code(403);
    exit(pjmcFsJson([
        'success' => false,
        'message' => 'Security verification failed.'
    ]));
}

// ==========================================
// TEST DOCUMENT
// ==========================================

$testId = bin2hex(random_bytes(16));

$path =
    '/pjmc_notification_connection_tests/' .
    $testId;

$documentName =
    'projects/pjmc-live-chat/databases/(default)/documents'
    . $path;

$result = [
    'success' => false,
    'project' => 'pjmc-live-chat',
    'create' => false,
    'read' => false,
    'update' => false,
    'delete' => false
];

$writeAttempted = false;

try {

    // ======================================
    // CREATE TEST DOCUMENT
    // ======================================

    $writeAttempted = true;

    pjmcFsCommit([
        [
            'update' => [
                'name' => $documentName,
                'fields' => [
                    'title' => [
                        'stringValue' => 'PJMC Firestore Test'
                    ],
                    'message' => [
                        'stringValue' => 'Connection working'
                    ],
                    'isRead' => [
                        'booleanValue' => false
                    ],
                    'createdAt' => [
                        'timestampValue' =>
                            gmdate('Y-m-d\TH:i:s\Z')
                    ]
                ]
            ],
            'currentDocument' => [
                'exists' => false
            ]
        ]
    ]);

    $result['create'] = true;

    // ======================================
    // READ DOCUMENT
    // ======================================

    $document = pjmcFsRequest(
        'GET',
        $path
    );

    if (
        ($document['fields']['title']['stringValue'] ?? '')
        !== 'PJMC Firestore Test'
    ) {
        throw new RuntimeException(
            'Read verification failed.'
        );
    }

    $result['read'] = true;

    // ======================================
    // UPDATE DOCUMENT
    // ======================================

    pjmcFsCommit([
        [
            'update' => [
                'name' => $documentName,
                'fields' => [
                    'isRead' => [
                        'booleanValue' => true
                    ]
                ]
            ],
            'updateMask' => [
                'fieldPaths' => ['isRead']
            ],
            'currentDocument' => [
                'exists' => true
            ]
        ]
    ]);

    // Verify updated value.

    $updated = pjmcFsRequest(
        'GET',
        $path
    );

    if (
        ($updated['fields']['isRead']['booleanValue'] ?? false)
        !== true
    ) {
        throw new RuntimeException(
            'Update verification failed.'
        );
    }

    $result['update'] = true;

} catch (Throwable $e) {

    $result['message'] =
        $e instanceof RuntimeException
        ? $e->getMessage()
        : 'Firestore test failed.';

} finally {

    // ======================================
    // DELETE TEMPORARY TEST DOCUMENT
    // ======================================

    if ($writeAttempted) {

        try {

            pjmcFsCommit([
                [
                    'delete' => $documentName
                ]
            ]);

            // Verify document no longer exists.

            try {

                pjmcFsRequest('GET', $path);

                $result['delete'] = false;

            } catch (RuntimeException $e) {

                if (
                    $e->getMessage() ===
                    'Google request failed (HTTP 404).'
                ) {
                    $result['delete'] = true;
                } else {
                    throw $e;
                }
            }

        } catch (Throwable $e) {

            $result['delete'] = false;

            $result['cleanup_required'] = true;

            $result['test_document'] = $path;
        }
    }
}

// ==========================================
// FINAL RESULT
// ==========================================

$result['success'] =
    $result['create'] &&
    $result['read'] &&
    $result['update'] &&
    $result['delete'];

if ($result['success']) {

    $result['message'] =
        'All Firestore operations successful.';

} elseif (empty($result['message'])) {

    $result['message'] =
        'One or more Firestore operations failed.';
}

echo pjmcFsJson($result);
