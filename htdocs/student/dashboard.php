<?php

error_reporting(E_ALL);
ini_set('display_errors', '0'); // Production: do not expose PHP errors to students.

/* =========================================================
   PJMC STUDENT SESSION
   Student session is completely separate from Admin session.

   IMPORTANT:
   - Same session name as login.php and heartbeat.php
   - 30-day PHP session cookie
   - No remember_token / token_expires_at columns used here
   - Existing login_sessions + Heartbeat system remains unchanged
   ========================================================= */

if(session_status()===PHP_SESSION_NONE){

    session_name('PJMC_STUDENT_SESSION');

    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 30,
        'path' => '/',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

require_once("../config.php");
date_default_timezone_set('Asia/Kolkata');

try {

    $conn->exec("SET time_zone = '+05:30'");

} catch (Throwable $e) {

    error_log(
        "Timezone setup: "
        . $e->getMessage()
    );
}


/* =========================================================
   NORMAL LOGIN CHECK
   ========================================================= */

if(empty($_SESSION['student_id'])){

    header("Location:login.php");
    exit;
}

/* =========================================================
   PJMC RESTRICTIONS — Step 5
   Login remains allowed. Only dashboard actions are restricted.
   Shared helper from Step 2; use a lightweight live-status endpoint.
   ========================================================= */
require_once __DIR__ . '/restrictions.php';

/* =========================================================
   PJMC NOTIFICATION BADGE — authenticated SQL snapshot
   Lightweight, read-only; no dashboard popup or admin FCM side effects.
   Firestore supplies live read state; SQL supplies eligibility and legacy rows.
   The student identity is always taken from the PHP session.
   ========================================================= */
if (isset($_GET['pjmc_notification_badge'])) {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('X-Content-Type-Options: nosniff');
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        http_response_code(405);
        header('Allow: GET');
        echo json_encode(['success' => false]);
        exit;
    }
    $badgeStudentId = (int)($_SESSION['student_id'] ?? 0);
    if ($badgeStudentId <= 0) {
        http_response_code(401);
        echo json_encode(['success' => false]);
        exit;
    }
    // This route never writes PHP session data. Release its lock early.
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    try {
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $badgeStudentStmt = $conn->prepare('SELECT id, class FROM students WHERE id = ? LIMIT 1');
        $badgeStudentStmt->execute([$badgeStudentId]);
        $badgeStudent = $badgeStudentStmt->fetch(PDO::FETCH_ASSOC);
        $badgeStudentStmt->closeCursor();
        if (!$badgeStudent) {
            http_response_code(403);
            echo json_encode(['success' => false]);
            exit;
        }
        $badgeStmt = $conn->prepare("
            SELECT n.id,
                CASE WHEN r.notification_id IS NULL THEN 0 ELSE 1 END AS is_read,
                UNIX_TIMESTAMP(LEAST(
                    DATE_ADD(n.created_at, INTERVAL 5 DAY),
                    COALESCE(n.expires_at, DATE_ADD(n.created_at, INTERVAL 5 DAY))
                )) AS expires_epoch
            FROM notifications n
            LEFT JOIN notification_reads r
                ON r.notification_id = n.id AND r.student_id = ?
            WHERE (n.student_id IS NULL OR n.student_id = ?)
              AND (n.class IS NULL OR FIND_IN_SET(?, n.class) > 0)
              AND n.deleted_at IS NULL
              AND n.created_at >= DATE_SUB(NOW(), INTERVAL 5 DAY)
              AND (n.expires_at IS NULL OR n.expires_at > NOW())
            ORDER BY n.id
        ");
        $badgeStmt->execute([$badgeStudentId, $badgeStudentId, (string)$badgeStudent['class']]);
        $items = [];
        while ($row = $badgeStmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = [
                'id' => (string)$row['id'],
                'is_read' => (int)$row['is_read'] === 1,
                'expires_ms' => (int)$row['expires_epoch'] * 1000
            ];
        }
        $badgeStmt->closeCursor();
        echo json_encode([
            'success' => true,
            'student_id' => (string)$badgeStudentId,
            'server_now_ms' => (int)round(microtime(true) * 1000),
            'items' => $items
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    } catch (Throwable $e) {
        error_log('PJMC Dashboard Notification Badge: ' . $e->getMessage());
        http_response_code(503);
        echo json_encode(['success' => false]);
    }
    exit;
}

if (isset($_GET['pjmc_restrictions_status'])) {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('X-Content-Type-Options: nosniff');

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'GET required.']);
        exit;
    }

    try {
        $liveRestrictions = pjmcGetStudentRestrictions($conn, (int)$_SESSION['student_id']);
        echo json_encode([
            'success' => true,
            'status' => 'ok',
            'restrictions' => $liveRestrictions,
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (Throwable $restrictionError) {
        error_log('PJMC Restriction Live Check: ' . $restrictionError->getMessage());
        http_response_code(503);
        echo json_encode(['success' => false, 'message' => 'Restriction verification unavailable.']);
    }
    exit;
}

/* =========================================================
   DAILY STUDENT SUVICHAR SUBMISSION STORAGE
   Existing dashboard/quotes system remains unchanged.
   ========================================================= */
if(!isset($_SESSION['suvichar_csrf'])){
    $_SESSION['suvichar_csrf']=bin2hex(random_bytes(32));
}
$suvicharCsrf=$_SESSION['suvichar_csrf'];

try{
    $conn->exec("
        CREATE TABLE IF NOT EXISTS student_quote_submissions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            student_id INT NOT NULL,
            student_name VARCHAR(255) NOT NULL DEFAULT '',
            quote_text TEXT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'Pending',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            approved_at DATETIME NULL DEFAULT NULL,
            approved_by VARCHAR(255) NULL DEFAULT NULL,
            display_date DATE NULL DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_sqs_status (status),
            KEY idx_sqs_student (student_id),
            KEY idx_sqs_display_date (display_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    /* Existing installations: add queue date safely if missing. */
    try{
        $conn->exec("ALTER TABLE student_quote_submissions ADD COLUMN display_date DATE NULL DEFAULT NULL AFTER approved_by");
    }catch(Throwable $alterError){
        /* Column already exists. */
    }
}catch(Throwable $e){
    error_log("Student Suvichar Table Error: ".$e->getMessage());
}

/* ==========================
Quote of the Day
========================== */

/* Suvichar day resets every morning at 5:00 AM (Asia/Kolkata). */
$suvicharNow=time();
$suvicharBoundary=strtotime(date('Y-m-d').' 05:00:00');
if($suvicharNow < $suvicharBoundary){
    $suvicharDate=date('Y-m-d',strtotime('-1 day'));
}else{
    $suvicharDate=date('Y-m-d');
}
$day=(int)date('z',strtotime($suvicharDate));

/*
 * Student Suvichar queue has priority.
 * Admin approval assigns one unique display_date per approved request.
 * Once that date is over, the same student Suvichar is never selected again.
 */
$studentQueueQuote=null;

try{
    $studentQueueStmt=$conn->prepare("
        SELECT
            quote_text AS quote,
            '' AS quote_hindi,
            student_name AS author,
            id
        FROM student_quote_submissions
        WHERE TRIM(LOWER(status))='approved'
          AND display_date=?
        ORDER BY id ASC
        LIMIT 1
    ");
    $studentQueueStmt->execute([$suvicharDate]);
    $studentQueueQuote=$studentQueueStmt->fetch(PDO::FETCH_ASSOC) ?: null;
}catch(Throwable $e){
    error_log("Student Suvichar Queue Read Error: ".$e->getMessage());
}

/*
 * Student Suvichar scheduled for today gets priority.
 * On empty student-queue days, fall back to the existing quotes database.
 */
$quote=$studentQueueQuote;

if(!$quote){

    $stmt=$conn->query("
        SELECT quote,quote_hindi,author
        FROM quotes
        WHERE status='Active'
        ORDER BY id
    ");

    $quotes=$stmt->fetchAll(PDO::FETCH_ASSOC);

    if(count($quotes)>0){
        $quote=$quotes[$day % count($quotes)];
    }
}

/* =========================================================
   SUVICHAR AUTO-POPUP RULES
   - Every fresh successful login forces one popup, even if the
     normal daily limit has already been reached.
   - During normal dashboard use, popup is shown at most 2 times
     per Suvichar-day (resets at 5 AM).
   - A forced login popup does NOT consume the normal daily quota.
   ========================================================= */
if(!isset($_SESSION['suvichar_shown_date']) || $_SESSION['suvichar_shown_date'] !== $suvicharDate){
    $_SESSION['suvichar_shown_date']  = $suvicharDate;
    $_SESSION['suvichar_shown_count'] = 0;
}

$suvicharForceShow = !empty($_SESSION['suvichar_force_show_once']);
if($suvicharForceShow){
    // Consume the one-time login flag so refreshes are not treated as new logins.
    unset($_SESSION['suvichar_force_show_once']);
}

$suvicharAutoShow = $suvicharForceShow || ($_SESSION['suvichar_shown_count'] < 2);

if($suvicharAutoShow && !$suvicharForceShow){
    $_SESSION['suvichar_shown_count']++;
}

/* ==========================
Student Details
========================== */

$student_id=$_SESSION['student_id'];

$stmt=$conn->prepare("SELECT * FROM students WHERE id=?");
$stmt->execute([$student_id]);
$student=$stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    session_destroy();
    header('Location:login.php');
    exit;
}

try {
    $pjmcStudentRestrictions = pjmcGetStudentRestrictions($conn, (int)$student_id);
} catch (Throwable $restrictionError) {
    error_log('PJMC Restriction Dashboard Check: ' . $restrictionError->getMessage());
    http_response_code(503);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="hi"><meta charset="utf-8"><title>PJMC</title>';
    echo '<body style="font-family:sans-serif;text-align:center;padding:50px">';
    echo '<h2>सुरक्षा जाँच अभी उपलब्ध नहीं है।</h2><p>कृपया थोड़ी देर बाद फिर से कोशिश करें।</p></body></html>';
    exit;
}

// Every protected POST on this dashboard is checked on the SERVER.
// Account block rejects all dashboard POSTs; photo block rejects both
// photo change and photo removal. Logout remains an independent route.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $pjmcPostAction = isset($_POST['photo_action']) ? 'photo' : 'general';
    $pjmcBlockedBy = pjmcStudentActionBlockType($pjmcStudentRestrictions, $pjmcPostAction);

    if ($pjmcBlockedBy !== null) {
        http_response_code(403);
        header('Cache-Control: no-store');
        $message = $pjmcBlockedBy === 'photo'
            ? 'Admin ने आपकी Photo Change और Remove करने की अनुमति बंद की है।'
            : 'Admin ने आपके Account पर प्रतिबंध लगाया है।';

        if (strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
            || strpos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode([
                'success' => false,
                'status' => 'restricted',
                'restriction_type' => $pjmcBlockedBy,
                'message' => $message,
            ], JSON_UNESCAPED_UNICODE);
        } else {
            header('Content-Type: text/html; charset=UTF-8');
            echo '<!doctype html><html lang="hi"><meta charset="utf-8"><title>PJMC Restriction</title>';
            echo '<body style="font-family:sans-serif;text-align:center;padding:42px">';
            echo '<h2>🔒 कार्रवाई प्रतिबंधित है</h2><p>';
            echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
            echo '</p><a href="dashboard.php">डैशबोर्ड पर वापस जाएँ</a></body></html>';
        }
        exit;
    }
}

/* =========================================================
   MARK SUVICHAR AS SEEN FOR THIS LOGIN SESSION
   Logout/login creates a fresh session, so the popup appears again.
   ========================================================= */
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action'] ?? '')==='mark_suvichar_seen'){
    header('Content-Type: application/json; charset=utf-8');

    try{
        $postedCsrf=(string)($_POST['suvichar_csrf'] ?? '');
        if(!hash_equals((string)$suvicharCsrf,$postedCsrf)){
            throw new RuntimeException('सुरक्षा सत्यापन विफल हुआ।');
        }

        $_SESSION['suvichar_seen_this_login']=true;

        echo json_encode([
            'success'=>true
        ],JSON_UNESCAPED_UNICODE);
    }catch(Throwable $e){
        http_response_code(400);
        echo json_encode([
            'success'=>false,
            'message'=>$e->getMessage() ?: 'सुविचार स्थिति save नहीं हो सकी।'
        ],JSON_UNESCAPED_UNICODE);
    }
    exit;
}

/* =========================================================
   MARK OFFER AS CLOSED FOR THIS LOGIN SESSION
   Logout/login creates a fresh session, so Offer appears again.
   While the same login remains active, Offer returns every 4 hours.
   ========================================================= */
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action'] ?? '')==='mark_offer_closed'){
    header('Content-Type: application/json; charset=utf-8');

    try{
        $postedCsrf=(string)($_POST['suvichar_csrf'] ?? '');
        if(!hash_equals((string)$suvicharCsrf,$postedCsrf)){
            throw new RuntimeException('सुरक्षा सत्यापन विफल हुआ।');
        }

        $_SESSION['offer_closed_this_login']=true;

        echo json_encode([
            'success'=>true
        ],JSON_UNESCAPED_UNICODE);
    }catch(Throwable $e){
        http_response_code(400);
        echo json_encode([
            'success'=>false,
            'message'=>$e->getMessage() ?: 'Offer स्थिति save नहीं हो सकी।'
        ],JSON_UNESCAPED_UNICODE);
    }
    exit;
}

/* =========================================================
   STUDENT SUVICHAR SUBMISSION HANDLER
   Saves as Pending; only approved entries enter the daily pool.
   ========================================================= */
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action'] ?? '')==='submit_student_suvichar'){

    header('Content-Type: application/json; charset=utf-8');

    try{
        $postedCsrf=(string)($_POST['suvichar_csrf'] ?? '');
        if(!hash_equals((string)$suvicharCsrf,$postedCsrf)){
            throw new RuntimeException('सुरक्षा सत्यापन विफल हुआ।');
        }

        $text=trim((string)($_POST['suvichar_text'] ?? ''));
        if($text===''){
            throw new RuntimeException('कृपया अपना सुविचार लिखें।');
        }
        if(mb_strlen($text)>1000){
            throw new RuntimeException('सुविचार 1000 अक्षरों से अधिक नहीं होना चाहिए।');
        }

        $studentName=trim((string)($student['student_name'] ?? ''));
        if($studentName===''){
            $studentName='Student';
        }

        $stmtSuvichar=$conn->prepare("
            INSERT INTO student_quote_submissions
                (student_id,student_name,quote_text,status)
            VALUES
                (?,?,?,'Pending')
        ");
        $stmtSuvichar->execute([
            (int)$_SESSION['student_id'],
            $studentName,
            $text
        ]);

        echo json_encode([
            'success'=>true,
            'message'=>'आपका सुविचार Admin Approval के लिए भेज दिया गया है।'
        ],JSON_UNESCAPED_UNICODE);
        exit;

    }catch(Throwable $e){
        http_response_code(400);
        echo json_encode([
            'success'=>false,
            'message'=>$e->getMessage() ?: 'सुविचार भेजा नहीं जा सका।'
        ],JSON_UNESCAPED_UNICODE);
        exit;
    }
}

/* =====================================================
   PJMC STUDENT NOTIFICATION COUNT
   Per-student read status; no destructive cleanup.
===================================================== */

$notifyCount = null;

try {
    $notify = $conn->prepare("
        SELECT COUNT(*)
        FROM notifications n
        WHERE (n.student_id IS NULL OR n.student_id = ?)
          AND (n.class IS NULL OR FIND_IN_SET(?, n.class) > 0)
          AND n.deleted_at IS NULL
          AND n.created_at >= DATE_SUB(NOW(), INTERVAL 5 DAY)
          AND (n.expires_at IS NULL OR n.expires_at > NOW())
          AND NOT EXISTS (
              SELECT 1
              FROM notification_reads r
              WHERE r.notification_id = n.id
                AND r.student_id = ?
          )
    ");
    $notify->execute([
        (int)$student['id'],
        (string)$student['class'],
        (int)$student['id']
    ]);
    $notifyCount = (int)$notify->fetchColumn();
} catch (Throwable $e) {
    error_log('PJMC Notification Count Error: ' . $e->getMessage());
}

/* =========================================================
   LOGIN / AUTHENTICATION GUARD
   Activity timeout must NOT destroy the 30-day student login.

   IMPORTANT:
   - student_id = authentication identity
   - session_id = activity/login_sessions record reference
   - A closed/stale activity record must NOT force a login page.
   - heartbeat.php is responsible for creating a fresh activity
     session when the previous one is no longer active.
========================================================= */

$loginSessionId = (int)($_SESSION['session_id'] ?? 0);

/*
 * Authentication is the only mandatory dashboard guard here.
 * The 30-day persistent session remains intact even when the
 * previous activity session has timed out.
 */
if(empty($_SESSION['student_id']) || $student_id <= 0){
    session_unset();
    session_destroy();
    header("Location:login.php");
    exit;
}

/*
 * If a session_id exists, inspect the record for compatibility and
 * debugging, but NEVER destroy the authenticated student session
 * merely because the activity record is closed/missing.
 */
$loginSession = null;

if($loginSessionId > 0){

    try{

        $loginSessionStmt=$conn->prepare("
            SELECT
                id,
                student_id,
                login_time,
                last_active,
                logout_time
            FROM login_sessions
            WHERE id=?
              AND student_id=?
            LIMIT 1
        ");

        $loginSessionStmt->execute([
            $loginSessionId,
            $student_id
        ]);

        $loginSession=$loginSessionStmt->fetch(PDO::FETCH_ASSOC) ?: null;

    }catch(Throwable $e){

        /*
         * Activity/session-record lookup failure must not log out an
         * otherwise authenticated student.
         */
        error_log(
            "Student Activity Session Check Error: ".$e->getMessage()
        );

        $loginSession=null;
    }
}

/* =========================================================
   STUDENT PHOTO ACTIONS
   Change / Remove photo are handled here so no extra PHP
   file is required.
   ========================================================= */

if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['photo_action'])){

    $photoAction = $_POST['photo_action'];

    /*
     * Simple CSRF protection
     */
    if(
        !isset($_POST['photo_csrf']) ||
        !isset($_SESSION['photo_csrf']) ||
        !hash_equals(
            $_SESSION['photo_csrf'],
            (string)$_POST['photo_csrf']
        )
    ){

        $_SESSION['photo_message'] = [
            'type' => 'error',
            'text' => 'Photo request सुरक्षित नहीं है। कृपया फिर से कोशिश करें।'
        ];

        header("Location: ".$_SERVER['PHP_SELF']);
        exit;
    }

    $uploadDir = __DIR__ . "/../uploads/students/";

    if(!is_dir($uploadDir)){
        @mkdir($uploadDir,0755,true);
    }

    if($photoAction === 'remove'){

        try{

            $oldPhoto = trim((string)($student['photo'] ?? ''));

            /*
             * Preserve the current photo in permanent history BEFORE removing
             * it from the students table. This also handles the case where the
             * student has never changed the photo before.
             */
            if(
                $oldPhoto !== '' &&
                strtolower(basename($oldPhoto)) !== 'default.png'
            ){

                /*
                 * Keep the existing history table architecture unchanged.
                 */
                $conn->exec("
                    CREATE TABLE IF NOT EXISTS student_photo_history (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        student_id INT NOT NULL,
                        photo VARCHAR(255) NOT NULL,
                        uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        PRIMARY KEY (id),
                        KEY idx_student_id (student_id),
                        KEY idx_uploaded_at (uploaded_at)
                    ) ENGINE=InnoDB
                    DEFAULT CHARSET=utf8mb4
                    COLLATE=utf8mb4_unicode_ci
                ");

                $oldPhotoBase = basename($oldPhoto);

                /*
                 * Do not create duplicate history entries.
                 */
                $historyCheck = $conn->prepare("
                    SELECT id
                    FROM student_photo_history
                    WHERE student_id=?
                      AND photo=?
                    LIMIT 1
                ");

                $historyCheck->execute([
                    $student_id,
                    $oldPhotoBase
                ]);

                if(!$historyCheck->fetchColumn()){

                    $history = $conn->prepare("
                        INSERT INTO student_photo_history
                            (student_id, photo, uploaded_at)
                        VALUES
                            (?, ?, NOW())
                    ");

                    $history->execute([
                        $student_id,
                        $oldPhotoBase
                    ]);
                }
            }

            /*
             * IMPORTANT:
             * Do NOT delete the physical photo file here.
             * Once it is in history, it must remain available there.
             */
            $removeStmt = $conn->prepare("
                UPDATE students
                SET photo=NULL
                WHERE id=?
                LIMIT 1
            ");

            $removeStmt->execute([$student_id]);

            $_SESSION['photo_message'] = [
                'type' => 'success',
                'text' => 'Profile photo सफलतापूर्वक हटा दिया गया।'
            ];

        }catch(Throwable $e){

            error_log("Student Photo Remove Error: ".$e->getMessage());

            $_SESSION['photo_message'] = [
                'type' => 'error',
                'text' => 'Photo हटाया नहीं जा सका। कृपया फिर से कोशिश करें।'
            ];
        }

        header("Location: ".$_SERVER['PHP_SELF']);
        exit;
    }


    if($photoAction === 'change'){

        if(
            !isset($_FILES['student_photo']) ||
            $_FILES['student_photo']['error'] !== UPLOAD_ERR_OK
        ){

            $_SESSION['photo_message'] = [
                'type' => 'error',
                'text' => 'कृपया एक photo चुनें।'
            ];

            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        }

        $file = $_FILES['student_photo'];

        /*
         * Maximum 5 MB
         */
        if((int)$file['size'] > 5 * 1024 * 1024){

            $_SESSION['photo_message'] = [
                'type' => 'error',
                'text' => 'Photo का आकार 5 MB से अधिक नहीं होना चाहिए।'
            ];

            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);

        $mime = $finfo->file($file['tmp_name']);

        $allowed = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp'
        ];

        if(!isset($allowed[$mime])){

            $_SESSION['photo_message'] = [
                'type' => 'error',
                'text' => 'केवल JPG, PNG या WEBP photo upload करें।'
            ];

            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        }

        $extension = $allowed[$mime];

        $newName =
            'student_' .
            $student_id .
            '_' .
            bin2hex(random_bytes(8)) .
            '.' .
            $extension;

        $newPath = $uploadDir . $newName;

        if(!move_uploaded_file($file['tmp_name'],$newPath)){

            $_SESSION['photo_message'] = [
                'type' => 'error',
                'text' => 'Photo upload नहीं हो पाया।'
            ];

            header("Location: ".$_SERVER['PHP_SELF']);
            exit;
        }

        try{

            $oldPhoto = trim((string)($student['photo'] ?? ''));

            /*
             * Photo history table is created only for the photo-change
             * flow. No other Dashboard system is touched.
             */
            $conn->exec("
                CREATE TABLE IF NOT EXISTS student_photo_history (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    student_id INT NOT NULL,
                    photo VARCHAR(255) NOT NULL,
                    uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (id),
                    KEY idx_student_id (student_id),
                    KEY idx_uploaded_at (uploaded_at)
                ) ENGINE=InnoDB
                DEFAULT CHARSET=utf8mb4
                COLLATE=utf8mb4_unicode_ci
            ");

            $conn->beginTransaction();

            /*
             * 1. Preserve the existing/current photo in history.
             *    If the photo was already recorded, do not duplicate it.
             */
            if(
                $oldPhoto !== '' &&
                strtolower(basename($oldPhoto)) !== 'default.png'
            ){

                $oldPhotoBase = basename($oldPhoto);

                $historyCheck = $conn->prepare("
                    SELECT id
                    FROM student_photo_history
                    WHERE student_id=?
                      AND photo=?
                    LIMIT 1
                ");

                $historyCheck->execute([
                    $student_id,
                    $oldPhotoBase
                ]);

                if(!$historyCheck->fetchColumn()){

                    $history = $conn->prepare("
                        INSERT INTO student_photo_history
                            (student_id, photo, uploaded_at)
                        VALUES
                            (?, ?, NOW())
                    ");

                    $history->execute([
                        $student_id,
                        $oldPhotoBase
                    ]);
                }
            }

            /*
             * 2. Update the current student photo exactly as before.
             */
            $updatePhoto = $conn->prepare("
                UPDATE students
                SET photo=?
                WHERE id=?
                LIMIT 1
            ");

            $updatePhoto->execute([
                $newName,
                $student_id
            ]);

            /*
             * 3. Also save the newly uploaded/current photo in history.
             *    Therefore Admin Photo History can show the current photo too.
             *    The duplicate check keeps history clean even if this block
             *    is ever reached more than once for the same filename.
             */
            $newHistoryCheck = $conn->prepare("
                SELECT id
                FROM student_photo_history
                WHERE student_id=?
                  AND photo=?
                LIMIT 1
            ");

            $newHistoryCheck->execute([
                $student_id,
                $newName
            ]);

            if(!$newHistoryCheck->fetchColumn()){

                $newHistory = $conn->prepare("
                    INSERT INTO student_photo_history
                        (student_id, photo, uploaded_at)
                    VALUES
                        (?, ?, NOW())
                ");

                $newHistory->execute([
                    $student_id,
                    $newName
                ]);
            }

            $conn->commit();

            /*
             * IMPORTANT:
             * Do NOT delete the old photo file here.
             * It is now part of Photo History and must remain available.
             */

            $_SESSION['photo_message'] = [
                'type' => 'success',
                'text' => 'Profile photo सफलतापूर्वक बदल दिया गया।'
            ];

        }catch(Throwable $e){

            if($conn->inTransaction()){
                $conn->rollBack();
            }

            /*
             * Database/history failure: remove only the newly uploaded
             * file created by this request. Existing photo remains safe.
             */
            if(is_file($newPath)){
                @unlink($newPath);
            }

            error_log("Student Photo Change Error: ".$e->getMessage());

            $_SESSION['photo_message'] = [
                'type' => 'error',
                'text' => 'Photo database में save नहीं हो पाया।'
            ];
        }

        header("Location: ".$_SERVER['PHP_SELF']);
        exit;
    }
}


/* ==========================
Student Photo
========================== */

if(!isset($_SESSION['photo_csrf'])){
    $_SESSION['photo_csrf'] = bin2hex(random_bytes(32));
}

$photoCsrf = $_SESSION['photo_csrf'];

$photo="../uploads/students/default.png";

if(!empty($student['photo'])){

$file="../uploads/students/".$student['photo'];

if(file_exists($file)){
$photo=$file;
}

}

/* DAILY SUVICHAR BACKGROUND IMAGE
   Resolve from the same server-side location as the existing student uploads. */
$suvicharBgRelative="../uploads/posters/suvichar-bg.jpg";
$suvicharBgFile=__DIR__."/../uploads/posters/suvichar-bg.jpg";
$suvicharBgUrl=$suvicharBgRelative;
if(file_exists($suvicharBgFile)){
    $suvicharBgUrl.='?v='.((int)@filemtime($suvicharBgFile));
}

/* ==========================
Greeting
========================== */

$hour=date("H");

if($hour<12){

$greeting="🌞 Good Morning";

}elseif($hour<17){

$greeting="☀️ Good Afternoon";

}else{

$greeting="🌙 Good Evening";

}

/* Suvichar popup greeting text (time-based, matches $greeting above) */
if($hour<12){
    $suvicharGreetingText="Good Morning ☀️";
}elseif($hour<17){
    $suvicharGreetingText="Good Afternoon ☀️";
}else{
    $suvicharGreetingText="Good Evening 🌙";
}

/* Daily Suvichar date display */
$hindiMonths=[
    1=>'जनवरी',2=>'फ़रवरी',3=>'मार्च',4=>'अप्रैल',
    5=>'मई',6=>'जून',7=>'जुलाई',8=>'अगस्त',
    9=>'सितम्बर',10=>'अक्टूबर',11=>'नवम्बर',12=>'दिसम्बर'
];
$hindiDays=[
    'Sunday'=>'रविवार','Monday'=>'सोमवार','Tuesday'=>'मंगलवार',
    'Wednesday'=>'बुधवार','Thursday'=>'गुरुवार','Friday'=>'शुक्रवार',
    'Saturday'=>'शनिवार'
];
$todayDateTs=strtotime($suvicharDate);
$todayDateText=date('d',$todayDateTs).' '.$hindiMonths[(int)date('n',$todayDateTs)].' '.date('Y',$todayDateTs);
$todayDayText=$hindiDays[date('l',$todayDateTs)] ?? date('l',$todayDateTs);


/* ==========================
   LIVE FEE STATUS
   ========================== */

$liveFeeStatus = "Paid";
$liveDue = 0.00;

try{

    $feeStatusStmt=$conn->prepare("
        SELECT *
        FROM fees
        WHERE student_id=?
        ORDER BY
            CASE
                WHEN transaction_type='payment'
                    THEN COALESCE(payment_date,entry_date)
                ELSE
                    COALESCE(entry_date,payment_date)
            END ASC,
            CASE
                WHEN transaction_type='payment'
                    THEN COALESCE(payment_time,entry_time)
                ELSE
                    COALESCE(entry_time,payment_time)
            END ASC,
            id ASC
    ");

    $feeStatusStmt->execute([
        $student_id
    ]);

    $feeRows=$feeStatusStmt->fetchAll(PDO::FETCH_ASSOC);

    $liveDue=0.00;
    $liveAdvance=0.00;

    foreach($feeRows as $feeRow){

        $transactionType=strtolower(
            trim(
                (string)($feeRow['transaction_type'] ?? '')
            )
        );

        $isDeleted=
            ((int)($feeRow['is_deleted'] ?? 0)===1);

        $isCancelled=
            (($feeRow['status'] ?? '')==='Cancelled');

        if($isDeleted || $isCancelled){
            continue;
        }

        if($transactionType==='fee'){

            $feeAmount=max(
                0,
                (float)($feeRow['amount'] ?? 0)
            );

            $feeDiscount=max(
                0,
                (float)($feeRow['discount'] ?? 0)
            );

            $feePaid=max(
                0,
                (float)($feeRow['paid_amount'] ?? 0)
            );

            $liveDue += $feeAmount;

            $discountUsed=min(
                $feeDiscount,
                $liveDue
            );

            $liveDue-=$discountUsed;

            if($feePaid>0){

                $paymentUsed=min(
                    $feePaid,
                    $liveDue
                );

                $liveDue-=$paymentUsed;

                $liveAdvance += max(
                    0,
                    $feePaid-$paymentUsed
                );
            }

        }elseif($transactionType==='payment'){

            $paid=max(
                0,
                (float)($feeRow['paid_amount'] ?? 0)
            );

            $discount=max(
                0,
                (float)($feeRow['discount'] ?? 0)
            );

            $discountUsed=min(
                $discount,
                $liveDue
            );

            $liveDue-=$discountUsed;

            $paymentUsed=min(
                $paid,
                $liveDue
            );

            $liveDue-=$paymentUsed;

            $liveAdvance += max(
                0,
                $paid-$paymentUsed
            );
        }
    }

    $liveDue=max(
        0,
        $liveDue
    );

    $liveAdvance=max(
        0,
        $liveAdvance
    );

    $liveFeeStatus=
        ($liveDue>0)
        ? "Due"
        : "Paid";

}catch(PDOException $e){

    /* Keep dashboard working if fee table is unavailable. */
    $liveDue=0.00;

    $liveFeeStatus=
        (($student['fee_status'] ?? '')==='Paid')
        ? "Paid"
        : "Due";
}

/* ==========================
   UPCOMING EVENTS
   Controlled from Admin Panel
   ========================== */
$upcomingEvents = [];

try{

    /*
     * Use the PHP application timezone (Asia/Kolkata) for schedule
     * comparisons so Show From / Show Until behave exactly as the
     * admin-selected date/time. This avoids a MySQL-server timezone
     * mismatch on shared hosting.
     */
    $eventNow=date('Y-m-d H:i:s');

    $eventStmt=$conn->prepare("
        SELECT
            id,
            title,
            event_date,
            status,
            photo,
            display_order,
            slide_seconds
        FROM upcoming_events
        WHERE status IN ('Upcoming','Ongoing')
          AND (show_from IS NULL OR show_from <= ?)
          AND (show_until IS NULL OR show_until >= ?)
        ORDER BY display_order ASC, event_date ASC, id ASC
    ");

    $eventStmt->execute([
        $eventNow,
        $eventNow
    ]);

    $upcomingEvents=$eventStmt->fetchAll(PDO::FETCH_ASSOC);

}catch(Throwable $e){

    /* Keep dashboard working if event table is unavailable. */
    $upcomingEvents=[];
    error_log("Upcoming Events Dashboard Error: ".$e->getMessage());
}

?>
<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
content="width=device-width,initial-scale=1">

<title>Student Dashboard</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<link rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">


<style>
*{margin:0;padding:0;box-sizing:border-box;font-family:'Segoe UI',Roboto,Arial,sans-serif}

:root{
  --neo:#e8ecf1;
  --dark:#2f3746;
  --title:#3b4453;
  --muted:#8a93a3;
  --red:#e0645f;
  --blue:#5b7fe0;
  --shadow-dark:#c3c9d1;
}

html{scroll-behavior:smooth}

body{
  min-height:100vh;
  padding:22px 12px 92px;
  color:var(--dark);
  background:var(--neo);
}

.header{
  width:100%;
  max-width:720px;
  margin:0 auto;
  padding:24px;
  color:var(--dark);
  border-radius:28px;
  background:var(--neo);
  box-shadow:10px 10px 24px var(--shadow-dark),-10px -10px 24px #fff;
  position:relative;
}

.language-switcher{position:absolute;top:20px;right:20px;z-index:30}
.language-btn{
  min-width:112px;height:40px;padding:0 14px;border:0;border-radius:20px;
  background:var(--neo);color:#5b6472;box-shadow:5px 5px 10px var(--shadow-dark),-5px -5px 10px #fff;
  font-size:13px;font-weight:700;cursor:pointer
}
.language-btn:active{transform:scale(.96)}
.language-menu{
  display:none;position:absolute;top:48px;right:0;width:155px;padding:7px;border-radius:15px;
  background:var(--neo);box-shadow:8px 8px 18px var(--shadow-dark),-8px -8px 18px #fff
}
.language-menu.show{display:block}
.language-option{
  width:100%;border:0;padding:10px 11px;border-radius:10px;background:transparent;
  color:#5b6472;text-align:left;font-size:13px;font-weight:700;cursor:pointer
}
.language-option:hover,.language-option.active{background:#dfe4ea;color:#4f68b8}

.profile{
  display:flex;align-items:center;gap:16px;
  margin-top:55px;margin-bottom:22px;
}
.profile img{
  width:74px;height:74px;border-radius:50%;object-fit:cover;flex-shrink:0;
  border:0;padding:5px;background:var(--neo);
  box-shadow:6px 6px 14px var(--shadow-dark),-6px -6px 14px #fff;
}
.name{font-size:19px;font-weight:700;color:var(--dark);margin-bottom:4px}
.small{font-size:13px;color:var(--muted);line-height:1.55}

.greeting-box{
  display:flex;align-items:center;gap:12px;
  margin:0 0 24px;padding:18px 20px;
  border:0;border-radius:20px;background:var(--neo);
  box-shadow:inset 6px 6px 12px var(--shadow-dark),inset -6px -6px 12px #fff;
}
.greeting-icon{font-size:28px}
.greeting-title{font-size:19px;font-weight:700;color:var(--title);margin-bottom:5px}
.greeting-sub{font-size:14px;color:#6b7280;line-height:1.5}

.cards{
  display:grid;grid-template-columns:repeat(2,1fr);gap:16px;padding:0;margin-bottom:22px
}
.card-box{
  position:relative;overflow:hidden;display:block;
  padding:20px 14px;text-align:center;text-decoration:none;
  border:0;border-radius:20px;background:var(--neo);color:var(--dark);
  box-shadow:7px 7px 16px var(--shadow-dark),-7px -7px 16px #fff;
  transition:transform .15s,box-shadow .15s;
}
.card-box:active{transform:scale(.96)}
.card-box i{
  display:flex;align-items:center;justify-content:center;width:48px;height:48px;
  margin:0 auto 10px;border-radius:14px;background:var(--neo);
  color:#5b7fe0;font-size:20px;
  box-shadow:inset 4px 4px 8px var(--shadow-dark),inset -4px -4px 8px #fff
}
.card-title{font-size:14px;font-weight:700;color:var(--title);margin-bottom:4px}
.card-box small{font-size:12px;font-weight:600}

.card-box .fee-status-row{
  display:flex;
  align-items:center;
  justify-content:center;
  gap:4px;
  min-height:19px;
  line-height:1;
}

.card-box .fee-status-eye{
  width:18px;
  height:18px;
  min-width:18px;
  min-height:18px;
  padding:0;
  margin:0;
  display:inline-flex;
  align-items:center;
  justify-content:center;
  border:0;
  border-radius:5px;
  background:var(--neo);
  color:var(--blue);
  box-shadow:1px 1px 3px var(--shadow-dark),-1px -1px 3px #fff;
  cursor:pointer;
  font-size:8px;
  line-height:1;
  position:static;
  flex:none;
}

/* IMPORTANT:
   .card-box i{} above normally makes every <i> 48x48.
   This override keeps the eye icon tiny. */
.card-box .fee-status-eye i{
  display:inline-flex;
  align-items:center;
  justify-content:center;
  width:auto;
  height:auto;
  min-width:0;
  min-height:0;
  margin:0;
  padding:0;
  border:0;
  border-radius:0;
  background:transparent;
  color:inherit;
  box-shadow:none;
  font-size:8px;
  line-height:1;
}

.card-box .fee-status-eye:active{
  transform:scale(.92);
  box-shadow:inset 1px 1px 3px var(--shadow-dark),inset -1px -1px 3px #fff;
}

.card-box .fee-hidden-amount{
  display:none;
  letter-spacing:1px;
  font-size:11px;
  line-height:1;
}


.text-muted{color:var(--muted)!important}
.text-danger{color:var(--red)!important}
.text-primary{color:var(--blue)!important}
.text-success{color:#5d9b76!important}
.text-warning{color:#c58b3c!important}
.text-info{color:#5b7fe0!important}

.section{
  padding:0;margin:0 0 22px
}
.section-title{
  margin:0 0 14px;font-size:18px;font-weight:700;color:var(--title)
}
.section .card{
  border:0!important;border-radius:20px!important;background:var(--neo)!important;
  box-shadow:7px 7px 16px var(--shadow-dark),-7px -7px 16px #fff!important;
  color:var(--dark)
}
.section .card-body{padding:18px}
.section .card:hover{transform:none}

.table{color:var(--dark)!important}
.table td{padding:10px 4px;border:0!important}
.table td:first-child{color:var(--muted)}
.table td:last-child{text-align:right;font-weight:700;color:var(--dark)}

.badge.bg-success{background:#dfeee5!important;color:#5d9b76!important;padding:7px 11px;border-radius:12px}

.row{--bs-gutter-x:16px}
.section .row{margin-left:-8px;margin-right:-8px}
.section .col-6{padding-left:8px;padding-right:8px}
.section .card.shadow{box-shadow:7px 7px 16px var(--shadow-dark),-7px -7px 16px #fff!important}

.bg-primary{
  background:var(--neo)!important;color:var(--dark)!important;
}
.bg-warning{
  background:var(--neo)!important;color:var(--dark)!important;
}
.bg-danger{background:var(--neo)!important;color:var(--red)!important}

.btn-primary,.btn-info{
  border:0;border-radius:14px;background:var(--neo)!important;color:var(--blue)!important;
  box-shadow:5px 5px 10px var(--shadow-dark),-5px -5px 10px #fff;
}
.btn-primary:active,.btn-info:active{transform:scale(.96)}

.quote-card p,.section p{color:#6b7280}

/* =========================================================
   DASHBOARD SUVICHAR TRIGGER + MODAL
   Uses the existing submit_student_suvichar backend only.
   ========================================================= */
.dashboard-suvichar-trigger-wrap{
  margin-top:16px;
  text-align:center;
}
.dashboard-suvichar-trigger{
  display:inline-flex;
  align-items:center;
  justify-content:center;
  gap:8px;
  min-height:44px;
  padding:0 18px;
  border:0;
  border-radius:14px;
  background:var(--neo);
  color:var(--blue);
  font-size:14px;
  font-weight:800;
  cursor:pointer;
  box-shadow:5px 5px 10px var(--shadow-dark),-5px -5px 10px #fff;
  transition:transform .15s,box-shadow .15s;
}
.dashboard-suvichar-trigger i{
  font-size:14px;
}
.dashboard-suvichar-trigger:active{
  transform:scale(.96);
  box-shadow:inset 3px 3px 7px var(--shadow-dark),inset -3px -3px 7px #fff;
}

.dashboard-suvichar-modal{
  position:fixed;
  inset:0;
  z-index:100002;
  display:none;
  align-items:center;
  justify-content:center;
  padding:18px;
  background:rgba(15,23,42,.58);
  backdrop-filter:blur(8px);
  -webkit-backdrop-filter:blur(8px);
  opacity:0;
  transition:opacity .2s ease;
}
.dashboard-suvichar-modal.show{
  display:flex;
  opacity:1;
}
.dashboard-suvichar-modal-card{
  position:relative;
  width:100%;
  max-width:520px;
  padding:24px;
  border-radius:24px;
  background:var(--neo);
  box-shadow:18px 18px 40px rgba(0,0,0,.28),-10px -10px 28px rgba(255,255,255,.16);
  transform:translateY(18px) scale(.94);
  transition:transform .22s ease;
}
.dashboard-suvichar-modal.show .dashboard-suvichar-modal-card{
  transform:translateY(0) scale(1);
}
.dashboard-suvichar-modal-close{
  position:absolute;
  top:12px;
  right:12px;
  width:36px;
  height:36px;
  border:0;
  border-radius:50%;
  background:var(--neo);
  color:#687386;
  font-size:24px;
  line-height:1;
  cursor:pointer;
  box-shadow:5px 5px 10px var(--shadow-dark),-5px -5px 10px #fff;
}
.dashboard-suvichar-modal-title{
  display:flex;
  align-items:center;
  gap:9px;
  padding-right:42px;
  margin-bottom:16px;
  color:var(--title);
  font-size:18px;
  font-weight:800;
}
.dashboard-suvichar-modal-title i{
  color:var(--blue);
}
.dashboard-suvichar-textarea{
  width:100%;
  min-height:120px;
  resize:vertical;
  padding:13px 14px;
  border:0;
  border-radius:16px;
  outline:none;
  background:var(--neo);
  color:var(--dark);
  font-size:14px;
  line-height:1.55;
  box-shadow:inset 4px 4px 9px var(--shadow-dark),inset -4px -4px 9px #fff;
}
.dashboard-suvichar-textarea::placeholder{
  color:#9aa2af;
}
.dashboard-suvichar-textarea:focus{
  box-shadow:inset 3px 3px 7px var(--shadow-dark),inset -3px -3px 7px #fff,0 0 0 3px rgba(91,127,224,.10);
}
.dashboard-suvichar-footer{
  display:flex;
  align-items:center;
  justify-content:space-between;
  gap:12px;
  margin-top:10px;
}
.dashboard-suvichar-counter{
  color:var(--muted);
  font-size:11px;
  font-weight:700;
}
.dashboard-suvichar-submit{
  min-width:120px;
  min-height:44px;
  padding:0 18px;
  border:0;
  border-radius:14px;
  background:var(--neo);
  color:var(--blue);
  font-weight:800;
  cursor:pointer;
  box-shadow:5px 5px 10px var(--shadow-dark),-5px -5px 10px #fff;
  transition:transform .15s,opacity .15s;
}
.dashboard-suvichar-submit:active{
  transform:scale(.96);
}
.dashboard-suvichar-submit:disabled{
  opacity:.65;
  cursor:not-allowed;
}
.dashboard-suvichar-message{
  min-height:20px;
  margin-top:10px;
  font-size:12px;
  line-height:1.45;
  font-weight:700;
}
.dashboard-suvichar-message.success{
  color:#5d9b76;
}
.dashboard-suvichar-message.error{
  color:var(--red);
}
@media(max-width:600px){
  .dashboard-suvichar-trigger{
    width:100%;
    min-height:46px;
  }
  .dashboard-suvichar-modal{
    padding:12px;
  }
  .dashboard-suvichar-modal-card{
    padding:20px 16px 16px;
    border-radius:22px;
  }
  .dashboard-suvichar-modal-title{
    font-size:16px;
  }
  .dashboard-suvichar-textarea{
    min-height:125px;
  }
  .dashboard-suvichar-footer{
    flex-direction:column;
    align-items:stretch;
  }
  .dashboard-suvichar-counter{
    text-align:right;
  }
  .dashboard-suvichar-submit{
    width:100%;
    min-height:48px;
  }
}



/* =========================================================
   PREMIUM DAILY SUVICHAR MODAL
   ========================================================= */
.suvichar-modal-dialog{max-width:1000px;width:calc(100vw - 24px);margin:16px auto}
.suvichar-modal-content{position:relative;overflow:hidden;border:1px solid rgba(255,208,92,.85);border-radius:28px;background:#dcbf91;box-shadow:0 24px 70px rgba(0,0,0,.45),0 0 0 1px rgba(255,255,255,.25) inset}
.suvichar-bg-image{position:absolute;inset:0;width:100%;height:100%;display:block;object-fit:cover;object-position:center;z-index:0}
.suvichar-modal-content::before{content:"";position:absolute;inset:0;background:linear-gradient(180deg,rgba(255,249,232,.24) 0%,rgba(255,247,225,.10) 52%,rgba(20,16,10,.36) 100%);pointer-events:none;z-index:1}
.suvichar-header,.suvichar-body,.suvichar-footer{position:relative;z-index:2}
.suvichar-header{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:18px 20px 10px;border:0!important;background:transparent!important}
.suvichar-brand{display:flex;align-items:center;gap:10px;min-width:0}
.suvichar-brand-mark{width:46px;height:46px;display:flex;align-items:center;justify-content:center;border-radius:15px;background:rgba(255,255,255,.84);color:#152b58;font-weight:900;letter-spacing:.5px;box-shadow:0 8px 22px rgba(0,0,0,.18)}
.suvichar-brand-title{font-size:20px;font-weight:900;letter-spacing:1.2px;color:#13264f;text-shadow:0 1px 8px rgba(255,255,255,.85)}
.suvichar-brand-sub{font-size:10px;color:#554e46;font-weight:700;letter-spacing:1px}
.suvichar-date{padding:9px 13px;border-radius:16px;background:rgba(255,250,240,.88);border:1px solid rgba(162,106,23,.18);box-shadow:0 8px 22px rgba(0,0,0,.15);text-align:right;white-space:nowrap}
.suvichar-date-label{display:block;font-size:10px;font-weight:800;color:#886c4c;letter-spacing:.5px}
.suvichar-date-main{display:block;font-size:14px;font-weight:900;color:#47311d}
.suvichar-date-day{display:block;margin-top:2px;font-size:11px;font-weight:800;color:#ad721f}
.suvichar-close{position:absolute;top:14px;right:14px;z-index:3;width:38px;height:38px;border:0;border-radius:50%;background:rgba(255,255,255,.90);color:#4c433b;box-shadow:0 7px 18px rgba(0,0,0,.20);font-size:26px;line-height:1}
.suvichar-hero{padding:4px 20px 6px;text-align:center}
.suvichar-student-photo-wrap{width:88px;height:88px;margin:0 auto 10px;padding:4px;border-radius:50%;background:linear-gradient(135deg,#fff3b8,#e5a42b,#fff7d0);box-shadow:0 10px 28px rgba(72,42,8,.25),0 0 0 2px rgba(255,255,255,.65)}
.suvichar-student-photo{width:100%;height:100%;display:block;border-radius:50%;object-fit:cover;border:3px solid rgba(255,255,255,.92);background:#eee}
.suvichar-good-morning{font-size:clamp(32px,6vw,56px);line-height:1;font-weight:900;font-style:italic;color:#57351e;text-shadow:0 2px 0 rgba(255,255,255,.75),0 7px 20px rgba(126,78,21,.18)}
.suvichar-dear-student{margin-top:5px;font-size:24px;font-weight:900;letter-spacing:.4px;background:linear-gradient(90deg,#ff9933 0%,#ff9933 32%,#ffffff 43%,#ffffff 57%,#138808 68%,#138808 100%);-webkit-background-clip:text;background-clip:text;color:transparent;-webkit-text-stroke:1px rgba(70,48,32,.18);filter:drop-shadow(0 2px 5px rgba(0,0,0,.14))}
.suvichar-tagline{margin-top:8px;font-size:13px;font-weight:800;color:#5b4b3d;letter-spacing:.6px}
.suvichar-card{margin:8px auto 0;max-width:820px;padding:7px 16px 6px;border-radius:28px;background:rgba(255,252,243,.91);border:1px solid rgba(255,213,132,.95);box-shadow:0 16px 40px rgba(98,56,9,.22),0 0 35px rgba(255,213,121,.18) inset}
.suvichar-card-label{display:inline-flex;align-items:center;gap:8px;padding:7px 16px;border-radius:999px;background:linear-gradient(135deg,#7d260e,#ba6b18);color:#fff7df;font-size:14px;font-weight:900;box-shadow:0 8px 20px rgba(112,48,10,.24)}
.suvichar-text{margin:5px auto 4px;color:#3f2b1e;font-size:clamp(18px,3vw,27px);line-height:1.28;font-weight:800;text-align:center}
.suvichar-author{margin:0;color:#7b5a3d;font-size:14px;font-weight:800;text-align:center}
.suvichar-footer{padding:5px 16px 6px;text-align:center;border:0!important}
.suvichar-actions{display:flex;gap:10px;flex-wrap:wrap;justify-content:center}
.suvichar-btn{min-height:48px;border:0;border-radius:16px;padding:0 20px;font-weight:900;transition:transform .15s,box-shadow .15s}
.suvichar-btn:active{transform:scale(.97)}
.suvichar-btn-primary{min-width:190px;color:#fff!important;background:linear-gradient(135deg,#ffaf00,#e98100);box-shadow:0 9px 26px rgba(223,132,0,.36),0 0 18px rgba(255,198,61,.42)}
.suvichar-btn-secondary{color:#69472e!important;background:rgba(255,249,235,.92);border:1px solid rgba(143,91,37,.18);box-shadow:0 7px 20px rgba(89,58,27,.16)}
.suvichar-form{display:none;margin-top:14px;padding:15px;border-radius:20px;background:rgba(255,251,242,.95);border:1px solid rgba(166,112,47,.16)}
.suvichar-form.show{display:block}
.suvichar-form textarea{width:100%;min-height:100px;resize:vertical;border:1px solid rgba(144,95,39,.18);border-radius:15px;padding:12px 13px;color:#3f2b1e;background:#fffdf8;outline:none;box-shadow:inset 2px 2px 8px rgba(120,83,32,.06)}
.suvichar-form textarea:focus{border-color:rgba(205,140,35,.55);box-shadow:0 0 0 4px rgba(247,181,53,.12)}
.suvichar-form-row{display:flex;gap:10px;margin-top:10px}
.suvichar-form-message{margin-top:9px;min-height:18px;font-size:12px;font-weight:700;color:#7b5a3d}
.suvichar-family-note{margin-top:2px;color:#fffdf8;font-size:10px;font-weight:800;text-shadow:0 2px 9px rgba(0,0,0,.42)}
@keyframes suvicharGlow{0%,100%{box-shadow:0 9px 26px rgba(223,132,0,.32),0 0 15px rgba(255,198,61,.30)}50%{box-shadow:0 12px 31px rgba(223,132,0,.40),0 0 25px rgba(255,214,102,.50)}}
.suvichar-btn-primary{animation:suvicharGlow 2.7s ease-in-out infinite}

.offer-modal-content{
  border:0;border-radius:22px;overflow:hidden;background:var(--neo);
  box-shadow:15px 15px 30px var(--shadow-dark),-15px -15px 30px #fff
}
.offer-modal-content .modal-header{background:var(--neo)!important;color:var(--title)!important;border:0}
.offer-modal-content .modal-footer{border:0}


@media(max-width:600px){
  body{padding:12px 10px 88px}
  .header{padding:20px;border-radius:28px}
  .language-switcher{top:16px;right:16px}
  .language-btn{min-width:98px;height:38px;font-size:12px}
  .profile{margin-top:52px}
  .profile img{width:70px;height:70px}
  .name{font-size:18px}
  .greeting-title{font-size:18px}
  .greeting-sub{font-size:12px}
  .cards{gap:14px}
  .card-box{padding:18px 10px;border-radius:20px}
  .card-box i{width:48px;height:48px}
  .section-title{font-size:17px}
  .suvichar-modal-dialog{margin:8px auto}
  .suvichar-header{padding:14px 12px 7px;align-items:flex-start}
  .suvichar-brand-title{font-size:17px}
  .suvichar-brand-sub{font-size:9px}
  .suvichar-brand-mark{width:40px;height:40px;border-radius:13px}
  .suvichar-date{padding:7px 9px;margin-right:42px}
  .suvichar-date-main{font-size:12px}
  .suvichar-date-day{font-size:10px}
  .suvichar-hero{padding:5px 12px 4px}
  .suvichar-dear-student{font-size:21px}.suvichar-tagline{font-size:11px}
  .suvichar-card{margin-top:6px;padding:8px 10px 7px;border-radius:21px}
  .suvichar-card-label{font-size:12px;padding:7px 13px}
  .suvichar-text{font-size:18px;line-height:1.32;margin:7px auto 5px}
  .suvichar-author{font-size:12px}
  .suvichar-footer{padding:5px 9px 6px}
  .suvichar-btn{width:100%;min-height:46px}
  .suvichar-form-row{flex-direction:column}
  .suvichar-close{top:10px;right:10px;width:34px;height:34px}
}






/* =========================================================
   PREMIUM STUDENT PHOTO
   ========================================================= */

.profile-photo-button{
    position:relative;
    width:92px;
    height:92px;
    min-width:92px;
    padding:0;
    border:0;
    border-radius:50%;
    background:transparent;
    cursor:pointer;
    display:flex;
    align-items:center;
    justify-content:center;
    isolation:isolate;
}

.profile-photo-button::before{
    content:"";
    position:absolute;
    inset:-5px;
    border-radius:50%;
    background:conic-gradient(
        #5b7fe0,
        #8b5cf6,
        #22c55e,
        #06b6d4,
        #5b7fe0
    );
    animation:photoGlowRotate 5s linear infinite;
    z-index:-2;
}

.profile-photo-button::after{
    content:"";
    position:absolute;
    inset:-9px;
    border-radius:50%;
    background:rgba(91,127,224,.16);
    filter:blur(10px);
    animation:photoGlowPulse 2s ease-in-out infinite;
    z-index:-3;
}

.profile-photo-button img{
    width:82px;
    height:82px;
    padding:4px;
    border-radius:50%;
    object-fit:cover;
    border:0;
    background:var(--neo);
    box-shadow:
        0 0 0 3px var(--neo),
        0 0 20px rgba(91,127,224,.35),
        6px 6px 14px var(--shadow-dark),
        -6px -6px 14px #fff;
    transition:transform .3s ease,filter .3s ease;
}

.profile-photo-button:hover img{
    transform:scale(1.05);
    filter:brightness(1.05);
}

@keyframes photoGlowRotate{
    to{transform:rotate(360deg)}
}

@keyframes photoGlowPulse{
    0%,100%{transform:scale(.92);opacity:.55}
    50%{transform:scale(1.08);opacity:1}
}

/* =========================================================
   PREMIUM PHOTO MODAL
   ========================================================= */

.photo-modal{
    position:fixed;
    inset:0;
    display:none;
    align-items:center;
    justify-content:center;
    padding:20px;
    background:rgba(15,23,42,.70);
    backdrop-filter:blur(10px);
    -webkit-backdrop-filter:blur(10px);
    z-index:100000;
    opacity:0;
    transition:opacity .25s ease;
}

.photo-modal.show{
    display:flex;
    opacity:1;
}

.photo-modal-card{
    position:relative;
    width:100%;
    max-width:430px;
    padding:30px 24px 24px;
    border-radius:30px;
    background:var(--neo);
    text-align:center;
    box-shadow:
        20px 20px 45px rgba(0,0,0,.30),
        -10px -10px 30px rgba(255,255,255,.12);
    transform:translateY(25px) scale(.88);
    transition:transform .3s cubic-bezier(.2,.8,.2,1);
}

.photo-modal.show .photo-modal-card{
    transform:translateY(0) scale(1);
}

.photo-modal-close{
    position:absolute;
    top:14px;
    right:14px;
    width:38px;
    height:38px;
    border:0;
    border-radius:50%;
    background:var(--neo);
    color:#687386;
    font-size:17px;
    box-shadow:
        5px 5px 10px var(--shadow-dark),
        -5px -5px 10px #fff;
    cursor:pointer;
    z-index:4;
}

.photo-modal-close:active{
    transform:scale(.92);
}

.photo-modal-title{
    margin:8px 40px 22px;
    font-size:22px;
    font-weight:800;
    color:var(--title);
}

.photo-glow-wrap{
    position:relative;
    width:250px;
    height:250px;
    margin:0 auto 25px;
    display:flex;
    align-items:center;
    justify-content:center;
}

.photo-glow-wrap::before{
    content:"";
    position:absolute;
    inset:0;
    border-radius:50%;
    background:conic-gradient(
        #5b7fe0,
        #8b5cf6,
        #22c55e,
        #06b6d4,
        #5b7fe0
    );
    animation:photoGlowRotate 5s linear infinite;
    box-shadow:
        0 0 22px rgba(91,127,224,.55),
        0 0 55px rgba(139,92,246,.25);
}

.photo-glow-wrap::after{
    content:"";
    position:absolute;
    inset:-14px;
    border-radius:50%;
    background:rgba(91,127,224,.22);
    filter:blur(18px);
    animation:photoGlowPulse 2s ease-in-out infinite;
    z-index:-1;
}

.photo-modal-image{
    position:relative;
    width:232px;
    height:232px;
    border-radius:50%;
    padding:6px;
    object-fit:cover;
    background:var(--neo);
    border:4px solid var(--neo);
    box-shadow:
        0 0 0 2px rgba(255,255,255,.7),
        0 12px 35px rgba(0,0,0,.25);
    z-index:2;
}

.photo-modal-subtitle{
    color:#7b8494;
    font-size:13px;
    margin:-8px 0 22px;
}

.photo-actions{
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:12px;
}

.photo-action{
    min-height:48px;
    border:0;
    border-radius:15px;
    font-weight:800;
    cursor:pointer;
    transition:.2s;
    display:flex;
    align-items:center;
    justify-content:center;
    gap:8px;
}

.photo-action:active{
    transform:scale(.96);
}

.photo-action.change{
    color:#4f6fd2;
    background:var(--neo);
    box-shadow:
        6px 6px 12px var(--shadow-dark),
        -6px -6px 12px #fff;
}

.photo-action.remove{
    color:#dc4d58;
    background:var(--neo);
    box-shadow:
        6px 6px 12px var(--shadow-dark),
        -6px -6px 12px #fff;
}

.photo-action:hover{
    transform:translateY(-2px);
}

/* =========================================================
   FULL-SCREEN PROFILE PHOTO PREVIEW
   New preview layer only — existing photo modal remains untouched.
   ========================================================= */
.profile-photo-fullscreen{
    position:fixed;
    inset:0;
    display:none;
    align-items:center;
    justify-content:center;
    padding:24px;
    background:rgba(0,0,0,.82);
    backdrop-filter:blur(12px);
    -webkit-backdrop-filter:blur(12px);
    z-index:100003;
    opacity:0;
    visibility:hidden;
    transition:opacity .22s ease,visibility .22s ease;
    cursor:zoom-out;
}

.profile-photo-fullscreen.show{
    display:flex;
    opacity:1;
    visibility:visible;
}

.profile-photo-fullscreen-img{
    display:block;
    width:auto;
    height:auto;
    max-width:92vw;
    max-height:88vh;
    object-fit:contain;
    object-position:center;
    border-radius:12px;
    box-shadow:0 24px 70px rgba(0,0,0,.55);
    transform:scale(.92);
    transition:transform .22s cubic-bezier(.2,.8,.2,1);
    cursor:default;
    user-select:none;
    -webkit-user-drag:none;
}

.profile-photo-fullscreen.show .profile-photo-fullscreen-img{
    transform:scale(1);
}

.profile-photo-fullscreen-close{
    position:absolute;
    top:18px;
    right:18px;
    width:46px;
    height:46px;
    display:flex;
    align-items:center;
    justify-content:center;
    padding:0;
    border:1px solid rgba(255,255,255,.22);
    border-radius:50%;
    background:rgba(0,0,0,.48);
    color:#fff;
    font-size:24px;
    line-height:1;
    cursor:pointer;
    box-shadow:0 8px 24px rgba(0,0,0,.35);
    z-index:2;
    transition:transform .18s ease,background .18s ease;
}

.profile-photo-fullscreen-close:hover{
    background:rgba(255,255,255,.16);
    transform:scale(1.05);
}

.profile-photo-fullscreen-close:active{
    transform:scale(.92);
}

#modalStudentPhoto{
    cursor:zoom-in;
}

@media(max-width:600px){
    .profile-photo-fullscreen{
        padding:14px;
    }

    .profile-photo-fullscreen-img{
        max-width:96vw;
        max-height:90vh;
        border-radius:10px;
    }

    .profile-photo-fullscreen-close{
        top:12px;
        right:12px;
        width:42px;
        height:42px;
        font-size:21px;
    }
}

/* =========================================================
   PREMIUM CONFIRMATION MODAL
   ========================================================= */

.confirm-modal{
    position:fixed;
    inset:0;
    display:none;
    align-items:center;
    justify-content:center;
    padding:20px;
    background:rgba(15,23,42,.72);
    backdrop-filter:blur(10px);
    -webkit-backdrop-filter:blur(10px);
    z-index:100001;
    opacity:0;
    transition:opacity .22s ease;
}

.confirm-modal.show{
    display:flex;
    opacity:1;
}

.confirm-card{
    width:100%;
    max-width:390px;
    padding:30px 24px 24px;
    border-radius:28px;
    background:var(--neo);
    text-align:center;
    box-shadow:
        20px 20px 45px rgba(0,0,0,.30),
        -10px -10px 30px rgba(255,255,255,.12);
    transform:scale(.88) translateY(18px);
    transition:transform .25s ease;
}

.confirm-modal.show .confirm-card{
    transform:scale(1) translateY(0);
}

.confirm-icon{
    width:82px;
    height:82px;
    margin:0 auto 18px;
    border-radius:50%;
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:32px;
    background:var(--neo);
    box-shadow:
        8px 8px 18px var(--shadow-dark),
        -8px -8px 18px #fff;
}

.confirm-icon.change{
    color:#5b7fe0;
    box-shadow:
        0 0 22px rgba(91,127,224,.25),
        8px 8px 18px var(--shadow-dark),
        -8px -8px 18px #fff;
}

.confirm-icon.remove{
    color:#dc4d58;
    box-shadow:
        0 0 22px rgba(220,77,88,.25),
        8px 8px 18px var(--shadow-dark),
        -8px -8px 18px #fff;
}

.confirm-title{
    color:var(--title);
    font-size:21px;
    font-weight:800;
    margin-bottom:9px;
}

.confirm-text{
    color:#7b8494;
    font-size:14px;
    line-height:1.65;
    margin-bottom:22px;
}

.confirm-actions{
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:12px;
}

.confirm-btn{
    min-height:47px;
    border:0;
    border-radius:14px;
    font-weight:800;
    cursor:pointer;
    transition:.2s;
}

.confirm-btn.cancel{
    color:#596273;
    background:var(--neo);
    box-shadow:
        6px 6px 12px var(--shadow-dark),
        -6px -6px 12px #fff;
}

.confirm-btn.primary{
    color:#fff;
    background:linear-gradient(135deg,#5b7fe0,#7b5fe7);
    box-shadow:
        0 8px 20px rgba(91,127,224,.28);
}

.confirm-btn.danger{
    color:#fff;
    background:linear-gradient(135deg,#e0645f,#c43d4a);
    box-shadow:
        0 8px 20px rgba(220,77,88,.28);
}

.confirm-btn:active{
    transform:scale(.96);
}



.photo-toast{
    position:fixed;
    left:50%;
    bottom:28px;
    transform:translate(-50%,20px);
    width:min(92vw,380px);
    padding:14px 17px;
    border-radius:16px;
    background:var(--neo);
    color:#5b6472;
    box-shadow:10px 10px 25px rgba(0,0,0,.18),-6px -6px 15px #fff;
    display:flex;
    align-items:center;
    gap:10px;
    font-size:13px;
    font-weight:700;
    opacity:0;
    pointer-events:none;
    transition:.25s ease;
    z-index:100002;
}

.photo-toast.show{
    opacity:1;
    transform:translate(-50%,0);
}

.photo-toast i{
    color:#dc4d58;
    font-size:19px;
}

/* Hidden upload input */
#studentPhotoInput{
    display:none;
}

@media(max-width:600px){

    .profile-photo-button{
        width:88px;
        height:88px;
        min-width:88px;
    }

    .profile-photo-button img{
        width:78px;
        height:78px;
    }

    .photo-glow-wrap{
        width:220px;
        height:220px;
    }

    .photo-modal-image{
        width:204px;
        height:204px;
    }

    .photo-modal-card{
        padding:27px 18px 20px;
    }

    .photo-modal-title{
        font-size:20px;
    }

}

.upcoming-events-carousel{
    position:relative;
    overflow:hidden;
    touch-action:pan-y;
}

.upcoming-events-track{
    position:relative;
    width:100%;
    min-height:270px;
}

.upcoming-event-slide{
    position:absolute;
    inset:0;
    width:100%;
    opacity:0;
    transform:translateX(18px);
    pointer-events:none;
    transition:opacity .45s ease,transform .45s ease;
}

.upcoming-event-slide.active{
    opacity:1;
    transform:translateX(0);
    pointer-events:auto;
}

.upcoming-event-card{
    overflow:hidden;
    margin-bottom:0!important;
}

.upcoming-event-photo{
    width:100%;
    height:180px;
    display:block;
    object-fit:contain;
    border-radius:14px;
    margin-bottom:14px;
    background:#eef2f7;
}

.upcoming-event-title{
    display:inline-block;
    font-size:15px;
    line-height:1.45;
}

.upcoming-event-status{
    flex:none;
    white-space:nowrap;
}

.upcoming-events-dots{
    display:flex;
    justify-content:center;
    align-items:center;
    gap:7px;
    margin-top:12px;
}

.upcoming-events-dot{
    width:7px;
    height:7px;
    padding:0;
    border:0;
    border-radius:50%;
    background:#c8ced8;
    box-shadow:2px 2px 4px #c3c9d1,-2px -2px 4px #fff;
    cursor:pointer;
    transition:transform .2s ease,background .2s ease;
}

.upcoming-events-dot.active{
    transform:scale(1.45);
    background:#5b7fe0;
}

.upcoming-events-counter{
    text-align:center;
    margin-top:7px;
    font-size:11px;
    color:var(--muted);
    font-weight:700;
}

@media(max-width:600px){
    .upcoming-events-track{
        min-height:245px;
    }

    .upcoming-event-photo{
        height:150px;
    }

    .upcoming-event-title{
        font-size:14px;
    }
}


/* =========================================================
   PHOTO EDITOR
   Native canvas editor: 1:1 crop, pan, zoom, rotate, filters.
   Processing stays entirely in-browser until final Apply.
   ========================================================= */

.photo-editor-modal{
    position:fixed;
    inset:0;
    display:none;
    align-items:center;
    justify-content:center;
    padding:12px;
    background:rgba(8,15,30,.78);
    backdrop-filter:blur(12px);
    -webkit-backdrop-filter:blur(12px);
    z-index:100003;
    opacity:0;
    transition:opacity .2s ease;
    overscroll-behavior:contain;
}

.photo-editor-modal.show{
    display:flex;
    opacity:1;
}

.photo-editor-card{
    position:relative;
    width:min(100%,560px);
    max-height:calc(100dvh - 24px);
    overflow:hidden;
    border-radius:28px;
    background:var(--neo);
    box-shadow:0 26px 70px rgba(0,0,0,.38);
    transform:translateY(18px) scale(.97);
    transition:transform .24s cubic-bezier(.2,.8,.2,1);
    display:flex;
    flex-direction:column;
}

.photo-editor-modal.show .photo-editor-card{
    transform:translateY(0) scale(1);
}

.photo-editor-head{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    padding:15px 16px 11px;
    flex:none;
}

.photo-editor-title-wrap{
    min-width:0;
}

.photo-editor-title{
    margin:0;
    font-size:19px;
    font-weight:900;
    color:var(--title);
}

.photo-editor-subtitle{
    margin-top:3px;
    font-size:11px;
    font-weight:700;
    color:var(--muted);
}

.photo-editor-close{
    width:38px;
    height:38px;
    flex:none;
    border:0;
    border-radius:50%;
    background:var(--neo);
    color:#687386;
    box-shadow:5px 5px 11px var(--shadow-dark),-5px -5px 11px #fff;
    cursor:pointer;
}

.photo-editor-stage-wrap{
    position:relative;
    width:min(92vw,470px);
    aspect-ratio:1/1;
    margin:3px auto 10px;
    border-radius:24px;
    padding:7px;
    background:var(--neo);
    box-shadow:inset 5px 5px 11px var(--shadow-dark),inset -5px -5px 11px #fff;
    flex:none;
}

.photo-editor-stage{
    position:relative;
    width:100%;
    height:100%;
    overflow:hidden;
    border-radius:19px;
    background:#0e1625;
    touch-action:none;
    user-select:none;
    -webkit-user-select:none;
}

.photo-editor-stage::after{
    content:"";
    position:absolute;
    inset:0;
    pointer-events:none;
    border-radius:19px;
    box-shadow:inset 0 0 0 1px rgba(255,255,255,.14),inset 0 0 0 999px rgba(0,0,0,.03);
}

#photoEditorCanvas{
    width:100%;
    height:100%;
    display:block;
    touch-action:none;
}

.photo-editor-crop-badge{
    position:absolute;
    top:12px;
    left:12px;
    z-index:3;
    display:inline-flex;
    align-items:center;
    gap:6px;
    padding:7px 10px;
    border-radius:999px;
    background:rgba(15,23,42,.72);
    color:#fff;
    font-size:10px;
    font-weight:900;
    letter-spacing:.35px;
    backdrop-filter:blur(8px);
    -webkit-backdrop-filter:blur(8px);
}

.photo-editor-hint{
    margin:0 auto 8px;
    padding:0 18px;
    color:var(--muted);
    font-size:11px;
    font-weight:700;
    text-align:center;
}

.photo-editor-tools{
    display:grid;
    grid-template-columns:repeat(4,1fr);
    gap:9px;
    padding:0 14px 12px;
    flex:none;
}

.photo-editor-tool{
    min-height:42px;
    border:0;
    border-radius:13px;
    background:var(--neo);
    color:#596576;
    font-size:11px;
    font-weight:900;
    box-shadow:5px 5px 10px var(--shadow-dark),-5px -5px 10px #fff;
    cursor:pointer;
}

.photo-editor-tool:active{
    transform:scale(.96);
    box-shadow:inset 3px 3px 7px var(--shadow-dark),inset -3px -3px 7px #fff;
}

.photo-editor-tool i{
    margin-right:5px;
    color:var(--blue);
}

.photo-editor-zoom{
    padding:0 16px 9px;
    flex:none;
}

.photo-editor-zoom-row{
    display:flex;
    align-items:center;
    gap:8px;
}

.photo-editor-zoom-label{
    width:48px;
    flex:none;
    text-align:center;
    font-size:10px;
    font-weight:900;
    color:var(--muted);
}

.photo-editor-zoom-btn{
    width:35px;
    height:35px;
    flex:none;
    border:0;
    border-radius:11px;
    background:var(--neo);
    color:#596576;
    box-shadow:4px 4px 8px var(--shadow-dark),-4px -4px 8px #fff;
    cursor:pointer;
}

.photo-editor-zoom-range{
    flex:1;
    min-width:0;
    accent-color:#5b7fe0;
}

.photo-filter-title{
    padding:0 16px 7px;
    font-size:11px;
    font-weight:900;
    color:var(--title);
    flex:none;
}

.photo-filter-scroller{
    display:flex;
    gap:10px;
    overflow-x:auto;
    padding:0 16px 11px;
    scroll-snap-type:x proximity;
    -webkit-overflow-scrolling:touch;
    overscroll-behavior-x:contain;
    scrollbar-width:none;
    flex:none;
}

.photo-filter-scroller::-webkit-scrollbar{
    display:none;
}

.photo-filter-btn{
    width:68px;
    min-width:68px;
    padding:5px 4px 7px;
    border:0;
    border-radius:15px;
    background:var(--neo);
    color:#646f80;
    box-shadow:5px 5px 10px var(--shadow-dark),-5px -5px 10px #fff;
    cursor:pointer;
    scroll-snap-align:start;
}

.photo-filter-btn.active{
    color:#4f6fd2;
    box-shadow:inset 3px 3px 8px var(--shadow-dark),inset -3px -3px 8px #fff;
}

.photo-filter-thumb{
    width:54px;
    height:54px;
    display:block;
    margin:0 auto 5px;
    border-radius:11px;
    object-fit:cover;
    background:#d7dce3;
}

.photo-filter-name{
    display:block;
    font-size:9px;
    font-weight:900;
    white-space:nowrap;
    overflow:hidden;
    text-overflow:ellipsis;
}

.photo-editor-actions{
    display:grid;
    grid-template-columns:1fr 1.3fr;
    gap:10px;
    padding:10px 16px 16px;
    flex:none;
    background:linear-gradient(180deg,rgba(232,236,241,0),rgba(232,236,241,.92) 25%);
}

.photo-editor-action{
    min-height:48px;
    border:0;
    border-radius:15px;
    font-weight:900;
    cursor:pointer;
}

.photo-editor-action.cancel{
    color:#596273;
    background:var(--neo);
    box-shadow:6px 6px 12px var(--shadow-dark),-6px -6px 12px #fff;
}

.photo-editor-action.apply{
    color:#fff;
    background:linear-gradient(135deg,#5b7fe0,#7b5fe7);
    box-shadow:0 9px 21px rgba(91,127,224,.28);
}

.photo-editor-action:disabled{
    opacity:.58;
    pointer-events:none;
}

.photo-editor-busy{
    position:absolute;
    inset:0;
    z-index:20;
    display:none;
    align-items:center;
    justify-content:center;
    border-radius:28px;
    background:rgba(11,18,32,.58);
    color:#fff;
    font-size:13px;
    font-weight:900;
    backdrop-filter:blur(5px);
    -webkit-backdrop-filter:blur(5px);
}

.photo-editor-busy.show{
    display:flex;
}

.photo-editor-busy-inner{
    display:flex;
    align-items:center;
    gap:10px;
    padding:12px 16px;
    border-radius:15px;
    background:rgba(17,24,39,.86);
    box-shadow:0 12px 30px rgba(0,0,0,.25);
}

.photo-editor-spinner{
    width:17px;
    height:17px;
    border:2px solid rgba(255,255,255,.28);
    border-top-color:#fff;
    border-radius:50%;
    animation:photoEditorSpin .75s linear infinite;
}

@keyframes photoEditorSpin{
    to{transform:rotate(360deg)}
}

@media(max-width:600px){
    .photo-editor-modal{
        padding:7px;
        align-items:flex-end;
    }

    .photo-editor-card{
        width:100%;
        max-height:calc(100dvh - 14px);
        border-radius:25px 25px 20px 20px;
    }

    .photo-editor-head{
        padding:12px 13px 9px;
    }

    .photo-editor-stage-wrap{
        width:min(94vw,430px);
        margin-bottom:8px;
    }

    .photo-editor-tools{
        gap:8px;
        padding:0 12px 10px;
    }

    .photo-editor-tool{
        min-height:40px;
        font-size:10px;
    }

    .photo-filter-scroller{
        padding-left:13px;
        padding-right:13px;
    }

    .photo-editor-actions{
        padding:8px 12px 13px;
    }
}

/* PJMC notification tile: scoped to avoid changing other dashboard cards. */
.card-box.pjmc-notification-tile .pjmc-bell-wrap {
    position: relative;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 10px;
}
.card-box.pjmc-notification-tile .pjmc-bell-wrap > i {
    margin: 0;
}
.card-box.pjmc-notification-tile .pjmc-bell-count {
    position: absolute;
    top: -6px;
    right: -10px;
    min-width: 23px;
    height: 23px;
    padding: 0 5px;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 2px solid #fff;
    border-radius: 20px;
    background: #e43b65;
    color: #fff;
    font-size: 10px;
    font-weight: 800;
    line-height: 1;
    box-shadow: 0 3px 9px rgba(228,59,101,.25);
}
.card-box.pjmc-notification-tile [hidden] { display:none !important; }
.card-box.pjmc-notification-tile .pjmc-notify-sync-note { display:block; margin-top:4px; font-size:10px; }
.card-box.pjmc-notification-tile .pjmc-notify-unread {
    color: #b82d50;
    font-weight: 700;
    font-size: 12px;
}
/* Student Information */

.pjmc-record-toggle > summary {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    min-height: 48px;
    padding: 12px 16px;
    border-radius: 20px;
    cursor: pointer;
    list-style: none;
}
.pjmc-record-toggle > summary::-webkit-details-marker { display: none; }
.pjmc-record-toggle > summary:focus-visible {
    outline: 2px solid var(--blue);
    outline-offset: 2px;
}
.pjmc-record-toggle .section-title {
    margin: 0;
    min-width: 0;
    overflow-wrap: anywhere;
}
.pjmc-record-action {
    flex: none;
    padding: 5px 10px;
    border-radius: 12px;
    color: #38569b;
    background: var(--neo);
    box-shadow: 3px 3px 7px var(--shadow-dark), -3px -3px 7px #fff;
    font-size: 13px;
    font-weight: 600;
}
.pjmc-record-action i { margin-right: 4px; color: var(--blue); }
.pjmc-record-toggle:not([open]) .when-open,
.pjmc-record-toggle[open] .when-closed { display: none; }
.pjmc-record-toggle .card-body { padding-top: 0; }
.pjmc-record {
    width: 100%;
    table-layout: fixed;
    border-collapse: collapse;
    color: var(--dark);
}
.pjmc-record th,
.pjmc-record td {
    padding: 12px 0;
    vertical-align: middle;
    line-height: 1.45;
    overflow-wrap: anywhere;
}
.pjmc-record tr + tr > * {
    border-top: 1px solid var(--shadow-dark);
}
.pjmc-record th {
    width: 52%;
    padding-right: 12px;
    text-align: left;
    color: var(--title);
    font-size: 14px;
    font-weight: 600;
}
.pjmc-record td {
    text-align: right;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}
.pjmc-record .field-label {
    display: flex;
    gap: 9px;
    align-items: center;
}
.pjmc-record .field-label i {
    width: 22px;
    flex: none;
    text-align: center;
    color: var(--blue);
}
.pjmc-record .badge {
    max-width: 100%;
    white-space: normal;
}
</style>




<!-- =========================================================
     PJMC STUDENT DASHBOARD: PRESS-AND-HOLD BLUE WATER WAVE
     Additive styling only; existing dashboard styles stay intact.
     ========================================================= -->
<style id="pjmc-dashboard-water-wave-style">
/* Paani ~90% tak bharta hai. Upar ~10% khali rehta hai jisme tez lehar
   chalti rehti hai aur lehar ki chotti (crest) 100% ko chhuti hai. */
.pjmc-wave-target{
    position:relative;
    isolation:isolate;
    overflow:hidden;
    touch-action:manipulation;
    -webkit-tap-highlight-color:transparent;
}
.pjmc-wave-target::before,
.pjmc-wave-target::after{
    content:"";
    position:absolute;
    left:0;
    top:100%;
    width:200%;
    height:200%;
    pointer-events:none;
    background-repeat:repeat-x,no-repeat;
    background-size:25% 6%,100% 95%;
    background-position:0 0,0 100%;
    transition:top .45s cubic-bezier(.22,.75,.28,1);
    will-change:top,transform;
}
/* peeche wali lehar (halki, ulti disha) */
.pjmc-wave-target::before{
    z-index:-2;
    opacity:.6;
    background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 14' preserveAspectRatio='none'%3E%3Cpath d='M0 7 C12.5 14 37.5 14 50 7 S87.5 0 100 7 V14 H0 Z' fill='%2366e6ff'/%3E%3C/svg%3E"),linear-gradient(180deg,#66e6ff 0%,#2fa8ff 100%);
}
/* aage wali lehar (gehri) */
.pjmc-wave-target::after{
    z-index:-1;
    background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 14' preserveAspectRatio='none'%3E%3Cpath d='M0 7 C12.5 0 37.5 0 50 7 S87.5 14 100 7 V14 H0 Z' fill='%2300d7ff'/%3E%3C/svg%3E"),linear-gradient(180deg,#00d7ff 0%,#168cff 45%,#006cff 100%);
}
.pjmc-wave-target.pjmc-wave-active::before{
    top:1%;
    animation:pjmcWaveBack .75s linear infinite;
}
.pjmc-wave-target.pjmc-wave-active::after{
    top:-1%;
    animation:pjmcWaveFront .95s linear infinite;
}
.pjmc-wave-target.pjmc-wave-active,
.pjmc-wave-target.pjmc-wave-active>span,
.pjmc-wave-target.pjmc-wave-active>i,
.pjmc-wave-target.pjmc-wave-active .language-arrow,
.pjmc-wave-target.pjmc-wave-active .card-title,
.pjmc-wave-target.pjmc-wave-active small{
    color:#fff!important;
}
/* translateX(-50%) = ek poora cycle, isliye loop bina jhatke chalta hai.
   Y me halka uchhal lehar ko upar-neeche karta hai. */
@keyframes pjmcWaveFront{
    0%{transform:translate(0,0)}
    50%{transform:translate(-25%,-1.5%)}
    100%{transform:translate(-50%,0)}
}
@keyframes pjmcWaveBack{
    0%{transform:translate(-50%,0)}
    50%{transform:translate(-25%,1.5%)}
    100%{transform:translate(0,0)}
}
@media(prefers-reduced-motion:reduce){
    .pjmc-wave-target::before,
    .pjmc-wave-target::after{
        transition:none;
        animation:none!important;
    }
}
</style>

<style id="pjmcStudentRestrictionStyle">
/* Premium PJMC Glass — student Account/Photo restriction overlays */
body.pjmc-account-locked { overflow:hidden!important; }
.pjmc-sec-overlay { position:fixed;inset:0;z-index:2147483500;display:none;
  align-items:center;justify-content:center;padding:18px;
  background:radial-gradient(circle at 15% 15%,rgba(39,81,160,.26),transparent 42%),
             rgba(2,7,19,.84);backdrop-filter:blur(18px) saturate(.75);
  -webkit-backdrop-filter:blur(18px) saturate(.75);overflow:auto;overscroll-behavior:contain; }
.pjmc-sec-overlay.show {display:flex;}
#pjmc-photo-warning {z-index:2147483499;}
.pjmc-sec-card {position:relative;width:min(100%,480px);margin:auto;overflow:hidden;
  border-radius:28px;border:1px solid rgba(153,196,255,.25);color:#f0f6ff;
  background:linear-gradient(145deg,rgba(18,34,62,.96),rgba(5,14,31,.97));
  box-shadow:0 30px 110px rgba(0,0,0,.66),0 0 45px rgba(57,114,234,.12),inset 0 1px rgba(255,255,255,.11);
  padding:clamp(22px,5vw,35px);text-align:center;font-family:system-ui,-apple-system,'Segoe UI',sans-serif; }
.pjmc-sec-card::before {content:"";position:absolute;width:220px;height:220px;top:-165px;right:-60px;
  background:#4776d9;filter:blur(80px);opacity:.43;pointer-events:none;}
.pjmc-sec-brand {display:inline-flex;align-items:center;gap:8px;font-size:11px;font-weight:800;
  letter-spacing:2.3px;color:#bad5ff;margin-bottom:22px;}
.pjmc-sec-brand-mark {display:inline-flex;align-items:center;justify-content:center;width:30px;height:30px;
  border-radius:9px;color:#e9f4ff;background:linear-gradient(135deg,#385fa6,#152848);font-size:11px;letter-spacing:0;}
.pjmc-sec-symbol {width:80px;height:80px;display:flex;align-items:center;justify-content:center;
  margin:0 auto 18px;border-radius:24px;font-size:32px;color:#d9e7ff;
  background:linear-gradient(145deg,#233f70,#132542);border:1px solid #85b0fb57;
  box-shadow:0 0 0 8px #5986db12,0 12px 34px #0006;}
.pjmc-sec-symbol.photo {color:#ffdead;background:linear-gradient(145deg,#624326,#31271e);border-color:#e8bc8166;}
.pjmc-sec-eyebrow {font-size:10px;font-weight:800;letter-spacing:2.7px;color:#ffb5bd;margin-bottom:12px;}
.pjmc-sec-eyebrow.photo {color:#f6c48c;}
.pjmc-sec-title {font-size:clamp(21px,5vw,27px);line-height:1.35;font-weight:850;margin:0 0 10px;color:#fff;}
.pjmc-sec-desc {color:#b9cae0;font-size:13px;line-height:1.7;margin:0 auto 20px;max-width:360px;}
.pjmc-sec-info {background:#ffffff09;border:1px solid #ffffff21;border-radius:18px;padding:15px;
  text-align:left;margin:0 auto 19px;}
.pjmc-sec-info-label {display:block;color:#90a9c9;font-size:10px;letter-spacing:1.25px;
  font-weight:800;text-transform:uppercase;margin-bottom:6px;}
.pjmc-sec-reason {font-size:13px;font-weight:600;color:#e7efff;line-height:1.5;white-space:pre-wrap;
  overflow-wrap:anywhere;margin:0;}
.pjmc-sec-timing {border:1px solid #559bff43;border-radius:16px;padding:13px;margin-bottom:20px;
  background:linear-gradient(120deg,#1b376552,#0f254252);}
.pjmc-sec-clock {font-variant-numeric:tabular-nums;font-weight:800;color:#ffcfce;
  font-size:clamp(19px,5vw,24px);letter-spacing:1px;margin:7px 0 5px;}
.pjmc-sec-valid {font-size:11px;color:#a6bddb;line-height:1.6;}
.pjmc-sec-actions {display:flex;gap:10px;flex-wrap:wrap;}
.pjmc-sec-link {display:flex;justify-content:center;align-items:center;gap:9px;min-height:48px;
  text-decoration:none!important;border-radius:14px;padding:12px 15px;font-weight:800;font-size:13px;
  flex:1 1 145px;transition:transform .16s,filter .16s;}
.pjmc-sec-link:focus-visible,.pjmc-sec-close:focus-visible {outline:3px solid #fff;outline-offset:3px;}
.pjmc-sec-link:hover {filter:brightness(1.1);transform:translateY(-1px);}
.pjmc-sec-whatsapp {background:linear-gradient(120deg,#32c97a,#13895c);color:#fff!important;}
.pjmc-sec-logout {background:#ffffff12;color:#e7efff!important;border:1px solid #ffffff34;}
.pjmc-sec-footnote {color:#7892b2;font-size:10px;margin:17px 0 0;}
.pjmc-sec-close {position:absolute;right:15px;top:15px;width:34px;height:34px;border-radius:50%;
  color:#eff6ff;background:#ffffff18;border:1px solid #ffffff35;cursor:pointer;}
@media(max-width:420px) {.pjmc-sec-card {border-radius:22px;padding:21px 18px;}.pjmc-sec-symbol {width:65px;height:65px;font-size:26px;}}
@media(prefers-reduced-motion:reduce) {.pjmc-sec-link {transition:none;}}
</style>


<!-- PJMC STUDENT LIVE CLOCK: isolated additive styles -->
<style id="pjmcStudentDashboardLiveClockStyle">
#pjmcStudentDashboardLiveClock {
    /* Anchored to the scrolling dashboard header, not the viewport. */
    position: absolute;
    top: 16px;
    left: 24px;
    z-index: 25;
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 4px;
    padding: 5px 7px 6px;
    border: 1px solid #d3dae4;
    border-radius: 13px;
    background: linear-gradient(145deg,#dce2e9,#eef2f7);
    box-shadow: inset 4px 4px 8px #bfc8d4,
                inset -4px -4px 8px #ffffff,
                0 1px 1px rgba(255,255,255,.95);
    color: #4566b0;
    pointer-events: auto;
    cursor: pointer;
    text-decoration: none;
    user-select: none;
    font-variant-numeric: tabular-nums;
}
#pjmcStudentDashboardLiveClock .pjmc-sdc-date {
    white-space: nowrap;
    color: #53647e;
    font-size: 10px;
    line-height: 12px;
    font-weight: 700;
}
#pjmcStudentDashboardLiveClock .pjmc-sdc-time {
    display: flex;
    align-items: center;
    gap: 3px;
    direction: ltr;
}
#pjmcStudentDashboardLiveClock .pjmc-sdc-digit {
    position: relative;
    display: block;
    width: 30px;
    height: 27px;
    flex: 0 0 30px;
    overflow: hidden;
    border-radius: 6px;
    border: 1px solid #c4cedc;
    background: linear-gradient(180deg,#cbd6e5 0%,#e5ecf5 49%,#d3deed 50%,#f3f6fa 100%);
    box-shadow: inset 2px 2px 4px rgba(85,104,135,.24),
                inset -2px -2px 4px rgba(255,255,255,.9);
    perspective: 120px;
    font-size: 19px;
    font-weight: 800;
    line-height: 25px;
    text-align: center;
}
#pjmcStudentDashboardLiveClock .pjmc-sdc-digit::after {
    content: '';
    position: absolute;
    inset: 50% 0 auto;
    height: 1px;
    background: rgba(94,113,150,.32);
    z-index: 3;
}
#pjmcStudentDashboardLiveClock .pjmc-sdc-value {
    display: block;
    height: 100%;
    line-height: 25px;
}
#pjmcStudentDashboardLiveClock .pjmc-sdc-flap {
    position: absolute;
    left: 0;
    right: 0;
    height: 50%;
    overflow: hidden;
    backface-visibility: hidden;
    -webkit-backface-visibility: hidden;
    visibility: hidden;
}
#pjmcStudentDashboardLiveClock .pjmc-sdc-flap span {
    position: absolute;
    left: 0;
    width: 100%;
    height: 25px;
    line-height: 25px;
}
#pjmcStudentDashboardLiveClock .pjmc-sdc-flap-top {
    top: 0;
    background: linear-gradient(#cbd6e5,#e5ecf5);
    box-shadow: inset 2px 2px 4px rgba(85,104,135,.24);
    transform-origin: bottom center;
    z-index: 2;
}
#pjmcStudentDashboardLiveClock .pjmc-sdc-flap-top span { top: 0; }
#pjmcStudentDashboardLiveClock .pjmc-sdc-flap-bottom {
    bottom: 0;
    background: linear-gradient(#d3deed,#f3f6fa);
    box-shadow: inset -2px -2px 4px rgba(255,255,255,.9);
    transform-origin: top center;
    z-index: 2;
}
#pjmcStudentDashboardLiveClock .pjmc-sdc-flap-bottom span { bottom: 0; }
#pjmcStudentDashboardLiveClock .pjmc-sdc-digit.pjmc-sdc-flipping .pjmc-sdc-flap-top {
    animation: pjmcSdcFlipTop .22s ease-in both;
}
#pjmcStudentDashboardLiveClock .pjmc-sdc-digit.pjmc-sdc-flipping .pjmc-sdc-flap-bottom {
    animation: pjmcSdcFlipBottom .24s .22s ease-out both;
}
@keyframes pjmcSdcFlipTop {
    0% { visibility: visible; transform: rotateX(0deg); }
    99% { visibility: visible; }
    100% { visibility: hidden; transform: rotateX(-90deg); }
}
@keyframes pjmcSdcFlipBottom {
    0% { visibility: visible; transform: rotateX(90deg); }
    100% { visibility: visible; transform: rotateX(0deg); }
}
#pjmcStudentDashboardLiveClock .pjmc-sdc-colon {
    font-size: 14px;
    line-height: 1;
    font-weight: 800;
    color: #5278ce;
}
#pjmcStudentDashboardLiveClock .pjmc-sdc-period {
    width: 18px;
    text-align: center;
    font-size: 9px;
    font-weight: 800;
}
@media (max-width:600px) {
    #pjmcStudentDashboardLiveClock {
        top: 10px;
        left: 20px;
    }
}
@media (max-width:340px) {
    #pjmcStudentDashboardLiveClock {
        left: 12px;
        padding: 4px 5px;
    }
    #pjmcStudentDashboardLiveClock .pjmc-sdc-digit {
        width: 25px;
        flex-basis: 25px;
        font-size: 17px;
    }
    #pjmcStudentDashboardLiveClock .pjmc-sdc-time { gap: 2px; }
}
@media (prefers-reduced-motion:reduce) {
    #pjmcStudentDashboardLiveClock .pjmc-sdc-flap { animation: none !important; }
}
/* Modal and restriction overlays remain above the non-interactive clock. */
body.modal-open #pjmcStudentDashboardLiveClock,
body.pjmc-account-locked #pjmcStudentDashboardLiveClock { visibility: hidden; }
#pjmcStudentDashboardLiveClock:focus-visible { outline: 2px solid #5278ce; outline-offset: 3px; }
</style>
<style>
#pj-notices [hidden]{display:none!important}
#pj-notices button{border:0;border-radius:12px;font:inherit;font-weight:650;min-height:42px;padding:6px 12px;color:#34558f;background:#e1e8f4;cursor:pointer}
#pj-notices button:focus-visible{outline:3px solid var(--blue);outline-offset:2px}
#pj-notices button:disabled{opacity:.45;cursor:default}
#pj-notices .pj-bars{display:flex;gap:4px;margin-bottom:10px}
#pj-notices .pj-bars span{border-radius:4px;flex:1;height:4px;overflow:hidden;background:#cbd3e1}
#pj-notices .pj-bars i{display:block;height:100%;background:var(--blue);transform-origin:left;transform:scaleX(0)}
#pj-notices .pj-meta,#pj-notices .pj-nav,#pj-notices .pj-controls,#pj-notices .pj-zoom-tools{display:flex;align-items:center;justify-content:space-between;gap:6px}
#pj-notices .pj-meta{font-size:.82rem;color:#526176;margin-bottom:10px}
#pj-notices .pj-slide{touch-action:pan-y pinch-zoom;overflow-wrap:anywhere}
#pj-notices h5{font-size:1.12rem;color:var(--title);margin:0 0 8px}
#pj-notices .pj-body{white-space:pre-line;color:var(--dark);margin:0}
#pj-notices .pj-body.short{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:4;overflow:hidden}
#pj-notices .pj-more{background:transparent;padding-inline:0}
#pj-notices .pj-media{display:grid;gap:10px}
#pj-notices .pj-media:not(:empty){margin-top:12px}
#pj-notices .pj-photo{padding:0;overflow:hidden;background:#dce3ed}
#pj-notices .pj-photo img{width:100%;max-height:240px;object-fit:contain;display:block}
#pj-notices .pj-nav{margin-top:14px}
#pj-notices .pj-nav button{min-width:44px}
#pj-notices .pj-player{position:relative;background:#101b2a;border-radius:15px;overflow:hidden;color:#fff;aspect-ratio:16/9}
#pj-notices .pj-player video,#pj-notices iframe{display:block;width:100%;height:100%;object-fit:contain;border:0}
#pj-notices .pj-play{position:absolute;inset:0;width:100%;height:100%;background:transparent;color:white;font-size:1.55rem;display:grid;place-content:center}
#pj-notices .pj-play span{background:#253954cf;border:1px solid #ffffff61;border-radius:50%;width:54px;height:54px;display:grid;place-content:center}
#pj-notices .pj-controls{position:absolute;inset:auto 0 0;color:white;background:#132338df;backdrop-filter:blur(9px);padding:4px 8px;transition:opacity .18s;font:12px/1.3 system-ui,sans-serif}
#pj-notices .pj-controls button{background:transparent;color:white;padding:4px;min-width:36px;min-height:36px}
#pj-notices .pj-controls input{min-width:24px;width:20%;flex:1;accent-color:#93b8ff;touch-action:none}
#pj-notices .pj-player.playing .pj-play span{visibility:hidden}
#pj-notices .pj-player.quiet .pj-controls:not(:focus-within){opacity:0;pointer-events:none}
#pj-notices .pj-player:fullscreen,#pj-notices .pj-player.pj-expanded{background:#070d16;width:100%;height:100%;border-radius:0}
#pj-notices .pj-player.pj-expanded{position:fixed;inset:0;z-index:2147483646}
#pj-notices .pj-zoom{border:0;border-radius:16px;padding:12px;background:#152238;width:min(95vw,850px);max-height:94vh;color:white}
#pj-notices .pj-zoom::backdrop{background:#0b1423cc}
#pj-notices .pj-zoom-tools{justify-content:flex-end;margin-bottom:8px}
#pj-notices .pj-photo-scroll{overflow:auto;max-height:76vh}
#pj-notices .pj-photo-scroll img{display:block;width:100%;max-width:none;height:auto}
</style>
</head>
<body>

<!-- Student Account Block: no close control; WhatsApp and logout are permitted. -->
<div id="pjmc-account-lock" class="pjmc-sec-overlay" aria-hidden="true">
  <section class="pjmc-sec-card" role="alertdialog" aria-modal="true" aria-labelledby="pjmcLockTitle" aria-describedby="pjmcLockDescription">
    <div class="pjmc-sec-brand"><span class="pjmc-sec-brand-mark">PJ</span> PJMC STUDENT ERP</div>
    <div class="pjmc-sec-symbol" aria-hidden="true"><i class="fa-solid fa-lock"></i></div>
    <div class="pjmc-sec-eyebrow">ACCOUNT RESTRICTED</div>
    <h2 class="pjmc-sec-title" id="pjmcLockTitle">आपका अकाउंट प्रतिबंधित है</h2>
    <p class="pjmc-sec-desc" id="pjmcLockDescription">आप Login कर सकते हैं, लेकिन Admin द्वारा प्रतिबंध हटाए जाने तक Dashboard की सुविधाएँ उपलब्ध नहीं होंगी।</p>
    <div class="pjmc-sec-info">
      <span class="pjmc-sec-info-label">प्रतिबंध का कारण</span>
      <p class="pjmc-sec-reason" id="pjmcAccountBlockReason">Admin द्वारा लगाया गया प्रतिबंध</p>
    </div>
    <div class="pjmc-sec-timing" aria-live="polite">
      <span class="pjmc-sec-info-label">प्रतिबंध समाप्त होने में</span>
      <div class="pjmc-sec-clock" id="pjmcAccountBlockCountdown">-- : -- : --</div>
      <div class="pjmc-sec-valid" id="pjmcAccountBlockUntil">समय की जानकारी लोड हो रही है...</div>
    </div>
    <div class="pjmc-sec-actions">
      <a class="pjmc-sec-link pjmc-sec-whatsapp" id="pjmcAccountBlockWhatsapp"
         href="https://wa.me/919117921793" target="_blank" rel="noopener noreferrer">
        <i class="fa-brands fa-whatsapp"></i> Contact Admin
      </a>
      <a class="pjmc-sec-link pjmc-sec-logout" href="logout.php">
        <i class="fa-solid fa-right-from-bracket"></i> Logout
      </a>
    </div>
    <p class="pjmc-sec-footnote">PJMC Administration • सुरक्षा और अनुशासन</p>
  </section>
</div>

<!-- Photo-only restriction: dashboard remains usable. -->
<div id="pjmc-photo-warning" class="pjmc-sec-overlay" aria-hidden="true">
  <section class="pjmc-sec-card" role="dialog" aria-modal="true" aria-labelledby="pjmcPhotoWarnTitle">
    <button type="button" class="pjmc-sec-close" id="pjmcPhotoWarnClose" aria-label="Close photo warning">
      <i class="fa-solid fa-xmark"></i>
    </button>
    <div class="pjmc-sec-brand"><span class="pjmc-sec-brand-mark">PJ</span> PJMC STUDENT ERP</div>
    <div class="pjmc-sec-symbol photo" aria-hidden="true"><i class="fa-solid fa-camera"></i></div>
    <div class="pjmc-sec-eyebrow photo">PHOTO UPDATE RESTRICTED</div>
    <h2 class="pjmc-sec-title" id="pjmcPhotoWarnTitle">Photo Update बंद है</h2>
    <p class="pjmc-sec-desc">Admin ने आपकी Photo Change और Remove करने की अनुमति अस्थायी रूप से बंद की है।</p>
    <div class="pjmc-sec-info">
      <span class="pjmc-sec-info-label">प्रतिबंध का कारण</span>
      <p class="pjmc-sec-reason" id="pjmcPhotoBlockReason">Admin द्वारा लगाया गया प्रतिबंध</p>
    </div>
    <div class="pjmc-sec-timing" aria-live="polite">
      <span class="pjmc-sec-info-label">समाप्ति</span>
      <div class="pjmc-sec-clock" id="pjmcPhotoBlockCountdown">-- : -- : --</div>
      <div class="pjmc-sec-valid" id="pjmcPhotoBlockUntil">समय की जानकारी लोड हो रही है...</div>
    </div>
    <div class="pjmc-sec-actions">
      <a class="pjmc-sec-link pjmc-sec-whatsapp" id="pjmcPhotoBlockWhatsapp"
         href="https://wa.me/919117921793" target="_blank" rel="noopener noreferrer">
        <i class="fa-brands fa-whatsapp"></i> Contact Admin
      </a>
      <button type="button" class="pjmc-sec-link pjmc-sec-logout" id="pjmcPhotoWarnOk">समझ गया</button>
    </div>
  </section>
</div>


<div class="header">
<!-- PJMC STUDENT LIVE CLOCK: server-initialized IST, no database access -->
<?php $pjmcSdcInitialEpoch = time(); ?>
<a id="pjmcStudentDashboardLiveClock" href="smart_clock.php"
     data-server-epoch="<?= (int)$pjmcSdcInitialEpoch ?>"
     aria-label="Open PJMC Smart Clock, Indian Standard Time">
    <time class="pjmc-sdc-date" datetime="<?= date('Y-m-d', $pjmcSdcInitialEpoch) ?>"><?= date('D, d M Y', $pjmcSdcInitialEpoch) ?></time>
    <div class="pjmc-sdc-time">
        <?php foreach (['h', 'i', 's'] as $pjmcSdcIndex => $pjmcSdcFormat): ?>
            <?php if ($pjmcSdcIndex > 0): ?><span class="pjmc-sdc-colon" aria-hidden="true">:</span><?php endif; ?>
            <span class="pjmc-sdc-digit" data-unit="<?= $pjmcSdcFormat ?>">
                <span class="pjmc-sdc-value"><?= date($pjmcSdcFormat, $pjmcSdcInitialEpoch) ?></span>
                <span class="pjmc-sdc-flap pjmc-sdc-flap-top" aria-hidden="true"><span></span></span>
                <span class="pjmc-sdc-flap pjmc-sdc-flap-bottom" aria-hidden="true"><span></span></span>
            </span>
        <?php endforeach; ?>
        <span class="pjmc-sdc-period"><?= date('A', $pjmcSdcInitialEpoch) ?></span>
    </div>
</a>

<!-- ================= LANGUAGE SWITCHER ================= -->

<div class="language-switcher">

    <button
        type="button"
        class="language-btn"
        id="languageBtn"
        onclick="toggleLanguageMenu()">

        🌐 <span id="currentLanguage">हिन्दी</span> ⌄

    </button>

    <div class="language-menu" id="languageMenu">

        <button
            type="button"
            class="language-option active"
            data-lang="hi"
            onclick="setLanguage('hi')">
            🇮🇳 हिन्दी
        </button>

        <button
            type="button"
            class="language-option"
            data-lang="mai"
            onclick="setLanguage('mai')">
            🌸 मैथिली
        </button>

        <button
            type="button"
            class="language-option"
            data-lang="en"
            onclick="setLanguage('en')">
            🇬🇧 English
        </button>

    </div>

</div>


<div class="profile">

<button
    type="button"
    class="profile-photo-button"
    onclick="openPhotoModal()"
    aria-label="Open profile photo"
    title="Profile Photo"
>
    <img
        src="<?php echo htmlspecialchars($photo); ?>"
        alt="Student Photo"
        id="dashboardStudentPhoto"
    >
</button>

<div>

<div class="greeting-box">

<div class="greeting-icon">

<?php

if($hour<12){

echo "🌞";

}elseif($hour<17){

echo "☀️";

}else{

echo "🌙";

}

?>

</div>

<div>

<div class="greeting-title">

<?php echo $greeting; ?>

</div>

<div class="greeting-sub">

Welcome Back,

<?php echo htmlspecialchars((string)($student['student_name'] ?? '')); ?>

🎓

</div>

</div>

</div>

<div class="name">

<?php echo htmlspecialchars((string)($student['student_name'] ?? '')); ?>

</div>

<div class="small">

Admission :
<?php echo htmlspecialchars((string)($student['admission_no'] ?? '')); ?>

<br>

Class :
<?php echo htmlspecialchars((string)($student['class'] ?? '')); ?>

|

Roll :
<?php echo htmlspecialchars($student['roll_no'] ?? 'N/A'); ?>

</div>

</div>

</div>

</div>
<!-- ======================
Dashboard Menu
====================== -->

<div class="cards">

<a href="profile.php" class="card-box">
<i class="fa-solid fa-user"></i>
<div class="card-title" data-i18n="my_profile">My Profile</div>
<small class="text-muted" data-i18n="view_profile">View Profile</small>
</a>

<a href="notifications.php" id="pjmcDashboardNotificationTile" class="card-box pjmc-notification-tile" data-sync-state="initial">

<div class="pjmc-bell-wrap">
    <i class="fa-solid fa-bell" aria-hidden="true"></i>
    <span id="pjmcDashboardNotificationBadge" class="pjmc-bell-count" aria-hidden="true" <?= ($notifyCount === null || $notifyCount <= 0) ? 'hidden' : '' ?>>
        <?= $notifyCount === null || $notifyCount <= 0 ? '' : ($notifyCount > 99 ? '99+' : $notifyCount) ?>
    </span>
</div>

<div class="card-title" data-i18n="notifications">Notifications</div>

<div aria-live="polite" aria-atomic="true">
    <small id="pjmcDashboardNotificationUnavailable" class="text-muted" data-i18n="notification_count_unavailable" <?= $notifyCount !== null ? 'hidden' : '' ?>>Count unavailable</small>
    <small id="pjmcDashboardNotificationUnread" class="pjmc-notify-unread" <?= ($notifyCount === null || $notifyCount <= 0) ? 'hidden' : '' ?>>
        <span id="pjmcDashboardNotificationNumber"><?= $notifyCount ?? 0 ?></span> <span data-i18n="notification_unread">Unread</span>
    </small>
    <small id="pjmcDashboardNotificationZero" class="text-muted" data-i18n="notification_up_to_date" <?= $notifyCount !== 0 ? 'hidden' : '' ?>>Up to date</small>
</div>
<small id="pjmcDashboardNotificationStale" class="text-muted pjmc-notify-sync-note" data-i18n="notification_live_unconfirmed" hidden>Live sync not confirmed</small>

</a>

<a href="fees.php" class="card-box">

<i class="fa-solid fa-indian-rupee-sign"></i>

<div class="card-title" data-i18n="fees">
Fees
</div>

<div class="fee-status-row">

<?php if($liveFeeStatus==="Due"){ ?>

    <small class="text-danger">
        Due • ₹***
    </small>

    <button
        type="button"
        class="fee-status-eye"
        onclick="
            event.preventDefault();
            event.stopPropagation();
            toggleFeeDue(this);
        "
        aria-label="Show due amount"
        title="Show Due"
    >
        <i class="fa-solid fa-eye"></i>
    </button>

    <small
        class="fee-hidden-amount text-danger"
        data-due="<?php echo number_format($liveDue,2); ?>"
    >
        ₹<?php echo number_format($liveDue,2); ?>
    </small>

<?php }else{ ?>

    <small class="text-success" data-i18n="paid">
        Paid
    </small>

<?php } ?>

</div>

</a>

<a href="games/index.php" class="card-box">
<i class="fa-solid fa-gamepad"></i>
<div class="card-title" data-i18n="games">Games</div>
<small class="text-primary" data-i18n="play_games">
Play & Learn
</small>
</a>

<a href="documents.php" class="card-box">
<i class="fa-solid fa-folder-open"></i>
<div class="card-title" data-i18n="documents">Documents</div>
<small class="text-muted" data-i18n="certificates">
Certificates
</small>
</a>

<a href="gallery/index.php" class="card-box">
    <i class="fa-solid fa-images"></i>
    <div class="card-title" data-i18n="gallery">Gallery</div>
    <small class="text-primary" data-i18n="photos_videos">Photos & Videos</small>
</a>

<a href="study/index.php" class="card-box">

<i class="fa-solid fa-book-open"></i>

<div class="card-title" data-i18n="study_material">Study Material</div>

<small class="text-success">

Notes & PDF

</small>

</a>

<a href="homework/index.php" class="card-box">

<i class="fa-solid fa-book-open-reader"></i>

<div class="card-title" data-i18n="homework">Homework</div>

<small class="text-warning">

Daily Assignment

</small>

</a>

<a href="website_art.php" class="card-box">
<i class="fa-solid fa-palette"></i>
<div class="card-title" data-i18n="student_art">Student Art</div>
<small class="text-info" data-i18n="student_art_subtitle">
Creative Corner
</small>
</a>

<a href="results.php" class="card-box">
<i class="fa-solid fa-square-poll-vertical"></i>
<div class="card-title" data-i18n="results">Results</div>
<small class="text-primary" data-i18n="academic">
Academic
</small>
</a>

</div>
<!-- ======================
Quick Status
====================== -->

<div class="section">

<h4 class="section-title">

<span data-i18n="quick_status">📊 Quick Status</span>

</h4>

<div class="row">

<div class="col-6 mb-3">

<div class="card shadow border-0 rounded-4">

<div class="card-body text-center">

<i class="fa-solid fa-user-check fa-2x text-success mb-2"></i>

<h5 class="mb-1">

<?php echo htmlspecialchars((string)($student['status'] ?? '')); ?>

</h5>

<small class="text-muted">

<span data-i18n="student_status">Student Status</span>

</small>

</div>

</div>

</div>

<div class="col-6 mb-3">

<div class="card shadow border-0 rounded-4">

<div class="card-body text-center">

<i class="fa-solid fa-money-bill-wave fa-2x text-primary mb-2"></i>

<h5 class="mb-1">

<?php echo htmlspecialchars((string)($student['fee_status'] ?? '')); ?>

</h5>

<small class="text-muted">

<span data-i18n="fee_status">Fee Status</span>

</small>

</div>

</div>

</div>

<div class="col-6 mb-3">

<div class="card shadow border-0 rounded-4">

<div class="card-body text-center">

<i class="fa-solid fa-school fa-2x text-warning mb-2"></i>

<h5 class="mb-1">

<?php echo htmlspecialchars((string)($student['class'] ?? '')); ?>

</h5>

<small class="text-muted">

<span data-i18n="current_class">Current Class</span>

</small>

</div>

</div>

</div>

<div class="col-6 mb-3">

<div class="card shadow border-0 rounded-4">

<div class="card-body text-center">

<i class="fa-solid fa-id-card fa-2x text-danger mb-2"></i>

<h5 class="mb-1">

<?php echo htmlspecialchars((string)($student['roll_no'] ?? 'N/A')); ?>

</h5>

<small class="text-muted">

<span data-i18n="roll_number">Roll Number</span>

</small>

</div>

</div>

</div>

</div>

</div>

<!-- ======================
Student Information
====================== -->

<div class="section">
    <div class="card shadow border-0 rounded-4">
        <details class="pjmc-record-toggle" id="pjmc-student-details">
            <summary>
                <span class="section-title" id="pjmc-record-title"
                      data-i18n="student_information">👨‍🎓 Student Information</span>
                <span class="pjmc-record-action">
                    <span class="when-closed">
                        <i class="fa-solid fa-eye" aria-hidden="true"></i>
                        <span data-i18n="show_student_info">Show</span>
                    </span>
                    <span class="when-open">
                        <i class="fa-solid fa-eye-slash" aria-hidden="true"></i>
                        <span data-i18n="hide_student_info">Hide</span>
                    </span>
                </span>
            </summary>
            <div class="card-body">
                <table class="pjmc-record" aria-labelledby="pjmc-record-title">
                    <tbody>
                    <?php
                    $pjmcInfoFields = [
                        'admission_no' => ['Admission No.', 'fa-id-card'],
                        'father_name'  => ['Father Name', 'fa-user'],
                        'mobile'       => ['Mobile', 'fa-mobile-screen-button'],
                        'status'       => ['Status', 'fa-circle-check'],
                    ];
                    foreach ($pjmcInfoFields as $fieldKey => [$label, $icon]):
                        $displayValue = htmlspecialchars(
                            (string) ($student[$fieldKey] ?? ''),
                            ENT_QUOTES | ENT_SUBSTITUTE,
                            'UTF-8'
                        );
                    ?>
                        <tr>
                            <th scope="row">
                                <span class="field-label">
                                    <i class="fa-solid <?= $icon ?>" aria-hidden="true"></i>
                                    <span data-i18n="<?= $fieldKey ?>"><?= $label ?></span>
                                </span>
                            </th>
                            <td>
                                <?php if ($fieldKey === 'status' && $displayValue !== ''): ?>
                                    <span class="badge bg-success"><?= $displayValue ?></span>
                                <?php else: ?>
                                    <?= $displayValue !== '' ? $displayValue : '—' ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </details>
    </div>
</div>
<!-- ==========================================
Latest Notice
========================================== -->

<?php
/* Active dashboard notices. published_at and expires_at are India-local DATETIME values. */
$pjStories = [];
try {
    $pjStoryQuery = $conn->query("SELECT n.id,n.title_hi,n.title_en,n.title_mai,
        n.body_hi,n.body_en,n.body_mai,n.published_at,m.media_type,m.media_path,m.poster_path
        FROM dashboard_notices n LEFT JOIN dashboard_notice_media m ON m.notice_id=n.id
        WHERE n.status='published' AND n.published_at IS NOT NULL
          AND n.published_at <= DATE_ADD(UTC_TIMESTAMP(), INTERVAL 330 MINUTE)
          AND (n.expires_at IS NULL OR n.expires_at > DATE_ADD(UTC_TIMESTAMP(), INTERVAL 330 MINUTE))
        ORDER BY n.display_order,n.id,m.display_order,m.id");
    while ($r = $pjStoryQuery->fetch(PDO::FETCH_ASSOC)) {
        $id = (int)$r['id'];
        if (!isset($pjStories[$id])) {
            $pjStories[$id] = array_intersect_key($r, array_flip([
                'title_hi','title_en','title_mai','body_hi','body_en','body_mai','published_at'
            ]));
            $pjStories[$id]['media'] = [];
        }
        $path = (string)$r['media_path'];
        $type = $r['media_type'];
        if (($type === 'photo' || $type === 'video')
            && preg_match('~^uploads/dashboard_notices/[a-f0-9]{32}\.(?:jpg|png|webp|mp4)$~D', $path)) {
            $entry = ['type'=>$type, 'src'=>'../'.$path];
            if ($type === 'video' && preg_match('~^uploads/dashboard_notices/[a-f0-9]{32}\.(?:jpg|png|webp)$~D', (string)$r['poster_path'])) {
                $entry['poster'] = '../'.$r['poster_path'];
            }
            $pjStories[$id]['media'][] = $entry;
        } elseif ($type === 'youtube' && preg_match('~^https://www\.youtube\.com/watch\?v=([A-Za-z0-9_-]{11})$~D', $path, $yt)) {
            $pjStories[$id]['media'][] = ['type'=>'youtube','id'=>$yt[1]];
        }
    }
} catch (Throwable $e) {
    error_log('PJMC student notices: '.$e->getMessage());
    $pjStories = [];
}
?>
<?php if ($pjStories): ?>
<section class="section" id="pj-notices" aria-labelledby="pj-notice-heading">
<h4 class="section-title" id="pj-notice-heading" data-i18n="latest_notice">📢 नवीनतम सूचना</h4>
<div class="card shadow border-0 rounded-4"><div class="card-body">
    <div class="pj-bars" aria-hidden="true"></div>
    <div class="pj-meta"><time></time><span class="pj-count"></span></div>
    <article class="pj-slide">
        <h5></h5><p class="pj-body"></p><button type="button" class="pj-more"></button>
        <div class="pj-media"></div>
    </article>
    <nav class="pj-nav" aria-label="Notices">
        <button type="button" class="pj-prev">‹</button>
        <button type="button" class="pj-timer"></button>
        <button type="button" class="pj-next">›</button>
    </nav>
</div></div>
<dialog class="pj-zoom">
    <div class="pj-zoom-tools"><button type="button" class="pj-out">−</button><button type="button" class="pj-in">+</button><button type="button" class="pj-close">×</button></div>
    <div class="pj-photo-scroll"><img alt=""></div>
</dialog>
<script type="application/json" class="pj-data"><?= json_encode(array_values($pjStories), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
</section>
<script>
(() => {
    const root = document.getElementById('pj-notices');
    if (!root) return;
    const get = s => root.querySelector(s);
    const slides = JSON.parse(get('.pj-data').textContent);
    if (!slides.length) return;
    const words = {
        hi:['पिछला','अगला','रोकें','जारी रखें','पूरा पढ़ें','कम दिखाएँ','फोटो खोलें','चलाएँ','रोकें','आवाज़','पूरी स्क्रीन','बंद करें','वीडियो नहीं चल सका','YouTube पर खोलें','समय','ज़ूम बढ़ाएँ','ज़ूम घटाएँ'],
        en:['Previous','Next','Pause slides','Resume slides','Read more','Show less','Open photo','Play','Pause','Sound','Fullscreen','Close','Video unavailable','Open on YouTube','Seek','Zoom in','Zoom out'],
        mai:['पछिला','अगिला','रोकू','आगाँ बढ़ाउ','पूरा पढ़ू','कम देखाउ','फोटो खोलू','चलाउ','रोकू','आवाज','पूरा स्क्रीन','बंद करू','वीडियो नहि चलल','YouTube पर खोलू','समय','पैघ करू','छोट करू']
    };
    let lang = 'hi';
    try { const saved = localStorage.getItem('pjmc_language'); if (Object.prototype.hasOwnProperty.call(words,saved)) lang = saved; } catch (_) {}
    const tr = i => words[lang][i];
    const el = (tag, cls) => { const n = document.createElement(tag); n.className = cls; return n; };
    const button = (cls, text, label) => {
        const b = el('button',cls); b.type='button'; b.textContent=text; b.setAttribute('aria-label',label); return b;
    };
    const media = get('.pj-media'), bars = get('.pj-bars'), body = get('.pj-body');
    const zoom = get('.pj-zoom'), photo = zoom.querySelector('img');
    let index=0, elapsed=0, last=0, raf=0, held=false, manual=false, expanded=false;
    let visible=false, gesture=null, suppressClick=0, zoomFactor=1, fullBox=null;
    const many=slides.length>1;
    const segments=slides.map(() => {
        const segment=el('span',''), fill=el('i','');
        segment.append(fill); bars.append(segment); return fill;
    });
    function fraction(v) {
        segments[index].style.transform='scaleX('+Math.max(0,Math.min(1,v))+')';
    }
    function canAdvance() {
        return many && visible && !document.hidden && !held && !manual && !expanded
            && !zoom.open && !media.querySelector('.pj-player') && elapsed<8000;
    }
    function tick(now) {
        raf=0;
        if (!canAdvance()) { last=0; return; }
        elapsed += last ? Math.min(now-last,250) : 0;
        last=now;
        fraction(elapsed/8000);
        if (elapsed>=8000 && index<slides.length-1) { show(index+1); return; }
        if (elapsed<8000) raf=requestAnimationFrame(tick);
    }
    function restartClock() {
        if (raf) cancelAnimationFrame(raf);
        last=0; raf=0;
        if (canAdvance()) raf=requestAnimationFrame(tick);
    }
    function label(elm,i) { elm.setAttribute('aria-label',tr(i)); elm.title=tr(i); }
    function textFor(s, key) {
        for (const l of [lang,'hi','en','mai']) {
            const text=s[key+'_'+l];
            if (typeof text==='string' && text.trim()) return text;
        }
        return '';
    }
    function setText() {
        const s=slides[index], title=get('h5');
        title.textContent=textFor(s,'title'); title.hidden=!title.textContent;
        body.textContent=textFor(s,'body'); body.hidden=!body.textContent;
        body.classList.toggle('short',!expanded);
        const more=get('.pj-more');
        more.textContent=tr(expanded?5:4);
        more.hidden=!expanded && body.scrollHeight<=body.clientHeight+1;
        const time=get('time');
        time.dateTime=(s.published_at||'').replace(' ','T')+'+05:30';
        const date=new Date(time.dateTime);
        time.textContent=Number.isNaN(+date)?'':date.toLocaleDateString(lang==='en'?'en-IN':lang==='mai'?'mai-IN':'hi-IN',{day:'numeric',month:'short',year:'numeric',timeZone:'Asia/Kolkata'});
        label(get('.pj-prev'),0);label(get('.pj-next'),1);
        get('.pj-timer').textContent=tr(manual?3:2);
        label(get('.pj-in'),15);label(get('.pj-out'),16);label(get('.pj-close'),11);
        zoom.setAttribute('aria-label',tr(6));
        media.querySelectorAll('[data-word]').forEach(n=>label(n,Number(n.dataset.word)));
        media.querySelectorAll('.pj-youtube-link').forEach(n=>n.textContent=tr(13));
    }
    function stopMedia() {
        media.querySelectorAll('video').forEach(v=>v.pause());
        media.querySelectorAll('iframe').forEach(f=>f.remove());
    }
    function closeOverlay() {
        if (zoom.open) zoom.close();
        if (fullBox) { fullBox.classList.remove('pj-expanded'); fullBox=null; }
        restartClock();
    }
    function openOverlay(kind) {
        history.pushState(Object.assign({},history.state,{pjNoticeOverlay:kind}),'',location.href);
    }
    function dismiss() {
        if (history.state && history.state.pjNoticeOverlay) history.back();
        else closeOverlay();
    }
    window.addEventListener('popstate',closeOverlay);
    zoom.addEventListener('cancel',e=>{e.preventDefault();dismiss();});
    get('.pj-close').onclick=dismiss;
    function resizePhoto(by) {zoomFactor=Math.max(1,Math.min(4,zoomFactor+by));photo.style.width=(100*zoomFactor)+'%';}
    get('.pj-in').onclick=()=>resizePhoto(.5);
    get('.pj-out').onclick=()=>resizePhoto(-.5);
    photo.ondblclick=()=>resizePhoto(zoomFactor>1?-3:1);
    document.addEventListener('keydown',e=>{if(e.key==='Escape' && fullBox)dismiss();});
    function wordButton(cls,text,i) {
        const b=button(cls,text,tr(i)); b.dataset.word=i; return b;
    }
    const stamp=s=>{const n=Math.max(0,Math.floor(s||0));return Math.floor(n/60)+':'+String(n%60).padStart(2,'0');};
    function makePlayer(m) {
        const box=el('div','pj-player'), v=el('video','');
        v.playsInline=true;v.preload='metadata';v.src=m.src;
        if(m.poster)v.poster=m.poster;
        const play=wordButton('pj-play','',7), glyph=el('span','');
        glyph.textContent='▶';play.append(glyph);
        const controls=el('div','pj-controls'), clock=el('span',''), seek=el('input','');
        clock.textContent='0:00 / 0:00';
        seek.type='range';seek.min='0';seek.max='100';seek.step='.1';seek.value='0';
        seek.dataset.word=14;label(seek,14);
        const mute=wordButton('','🔊',9), full=wordButton('','⛶',10);
        controls.append(clock,seek,mute,full);box.append(v,play,controls);
        let timeout;
        function reveal() {
            box.classList.remove('quiet');clearTimeout(timeout);
            if (!v.paused) timeout=setTimeout(()=>box.classList.add('quiet'),2300);
        }
        box.onpointermove=reveal;
        v.onplay=()=>{
            media.querySelectorAll('video').forEach(other=>{if(other!==v)other.pause();});
            media.querySelectorAll('iframe').forEach(f=>{const host=f.parentNode;f.remove();host.querySelector('button').hidden=false;});
            box.classList.add('playing'); play.dataset.word=8;label(play,8);reveal();
        };
        v.onpause=()=>{
            box.classList.remove('playing','quiet');clearTimeout(timeout);
            play.dataset.word=7;label(play,7);
        };
        const sync=()=>{
            if (!Number.isFinite(v.duration)||!v.duration) return;
            clock.textContent=stamp(v.currentTime)+' / '+stamp(v.duration);
            seek.value=100*v.currentTime/v.duration;
            if(v.currentTime>0)fraction(v.currentTime/v.duration);
        };
        v.ontimeupdate=sync;v.onloadedmetadata=sync;
        v.onended=()=>{
            if (fullBox || document.fullscreenElement || zoom.open) return;
            if(index<slides.length-1 && !media.querySelector('.pj-youtube') &&
                Array.from(media.querySelectorAll('video')).every(other=>other.ended))show(index+1);
        };
        play.onclick=async()=>{
            if(!v.paused) {v.pause();return;}
            try {await v.play();} catch (_) {if(box.isConnected)clock.textContent=tr(12);}
        };
        v.onerror=()=>{clock.textContent=tr(12);box.classList.remove('quiet');};
        seek.oninput=()=>{if(Number.isFinite(v.duration))v.currentTime=Number(seek.value)*v.duration/100;reveal();};
        mute.onclick=()=>{v.muted=!v.muted;mute.textContent=v.muted?'🔇':'🔊';mute.setAttribute('aria-pressed',String(v.muted));reveal();};
        full.onclick=async()=>{
            if(fullBox) {dismiss();return;}
            if(document.fullscreenElement) {await document.exitFullscreen();return;}
            try {await box.requestFullscreen();}
            catch (_) {fullBox=box;box.classList.add('pj-expanded');openOverlay('video');}
        };
        return box;
    }
    function addMedia(m) {
        if(m.type==='video'){media.append(makePlayer(m));return;}
        if(m.type==='photo'){
            const b=wordButton('pj-photo','',6), img=el('img','');
            img.src=m.src;img.alt='';img.loading='lazy';b.append(img);media.append(b);
            b.onclick=()=>{park();zoomFactor=1;photo.style.width='100%';photo.src=m.src;zoom.showModal();openOverlay('photo');restartClock();};
            return;
        }
        const box=el('div','pj-player pj-youtube'), b=wordButton('pj-play','',7),g=el('span','');
        g.textContent='▶'; b.append(g);box.append(b);media.append(box);
        const link=el('a','pj-youtube-link');link.textContent=tr(13);
        link.href='https://www.youtube.com/watch?v='+m.id;link.target='_blank';link.rel='noopener noreferrer';media.append(link);
        b.onclick=()=>{
            media.querySelectorAll('video').forEach(v=>v.pause());
            media.querySelectorAll('iframe').forEach(f=>{const host=f.parentNode;f.remove();host.querySelector('button').hidden=false;});
            const frame=el('iframe','');frame.allow='autoplay; fullscreen';frame.allowFullscreen=true;
            frame.title='YouTube';frame.src='https://www.youtube-nocookie.com/embed/'+m.id+'?autoplay=1&playsinline=1';
            b.hidden=true;box.append(frame);
        };
    }
    function show(i) {
        if(i<0||i>=slides.length)return;
        stopMedia();media.replaceChildren();index=i;elapsed=0;expanded=false;manual=false;
        slides[i].media.forEach(addMedia);
        segments.forEach((f,k)=>f.style.transform='scaleX('+(k<i?1:0)+')');
        bars.hidden=!many;get('.pj-nav').hidden=!many;get('.pj-count').textContent=many?(i+1)+'/'+slides.length:'';
        get('.pj-prev').disabled=i===0;get('.pj-next').disabled=i===slides.length-1;
        get('.pj-timer').hidden=!!media.querySelector('.pj-player');
        setText();restartClock();
    }
    get('.pj-prev').onclick=()=>show(index-1);get('.pj-next').onclick=()=>show(index+1);
    get('.pj-more').onclick=()=>{expanded=!expanded;setText();restartClock();};
    get('.pj-timer').onclick=()=>{manual=!manual;setText();restartClock();};
    const region=get('.pj-slide');
    region.onpointerdown=e=>{
        if(!e.isPrimary || e.target.closest('.pj-controls,iframe,input') || fullBox || document.fullscreenElement)return;
        gesture={x:e.clientX,y:e.clientY};held=true;restartClock();
    };
    function finish(e) {
        if(!gesture)return;
        const dx=e.clientX-gesture.x,dy=e.clientY-gesture.y;
        gesture=null;held=false;restartClock();
        if(e.type==='pointerup' && Math.abs(dx)>50 && Math.abs(dx)>Math.abs(dy)*1.3){
            suppressClick=performance.now()+450;show(index+(dx<0?1:-1));
        }
    }
    window.addEventListener('pointerup',finish);
    window.addEventListener('pointercancel',finish);
    region.addEventListener('click',e=>{
        if(performance.now()<suppressClick){e.preventDefault();e.stopImmediatePropagation();}
    },true);
    function park() {
        stopMedia();
        media.querySelectorAll('.pj-youtube button').forEach(b=>b.hidden=false);
        held=false;gesture=null;last=0;
    }
    document.addEventListener('visibilitychange',()=>{if(document.hidden)park();restartClock();});
    window.addEventListener('pagehide',park);
    window.addEventListener('pjmc-notice-language',e=>{if(words[e.detail]){lang=e.detail;setText();}});
    window.addEventListener('resize',setText);
    new IntersectionObserver(([entry])=>{
        visible=entry.isIntersecting;
        if(!visible && !fullBox && !document.fullscreenElement && !zoom.open)park();
        restartClock();
    }).observe(root);
    show(0);
})();
</script>
<?php endif; ?>

</div>

</div>

<!-- ==========================================
Upcoming Events
========================================== -->

<div class="section">

<h4 class="section-title">

<span data-i18n="upcoming_events">📅 Upcoming Events</span>

</h4>

<?php if(empty($upcomingEvents)){ ?>

<div class="card shadow border-0 rounded-4">

<div class="card-body text-center text-muted">

<i class="fa-regular fa-calendar-xmark mb-2" style="font-size:28px;"></i>

<div>No upcoming events.</div>

</div>

</div>

<?php }else{ ?>

<div
    class="upcoming-events-carousel"
    id="upcomingEventsCarousel"
    aria-label="Upcoming Events"
>

<div class="upcoming-events-track" id="upcomingEventsTrack">

<?php foreach($upcomingEvents as $eventIndex=>$event){ ?>

<?php
$eventTitle=trim((string)($event['title'] ?? ''));
$eventDate=(string)($event['event_date'] ?? '');
$eventStatus=(string)($event['status'] ?? 'Upcoming');
$eventPhoto=trim((string)($event['photo'] ?? ''));
$eventPhotoPath='';
$eventSlideSeconds=max(3,min(30,(int)($event['slide_seconds'] ?? 5)));

if($eventPhoto !== ''){
    $candidateEventPhoto=
        __DIR__ . '/../uploads/upcoming-events/' .
        basename($eventPhoto);

    if(is_file($candidateEventPhoto)){
        $eventPhotoPath=
            '../uploads/upcoming-events/' .
            basename($eventPhoto);
    }
}

$eventStatusClass=
    ($eventStatus==='Ongoing')
    ? 'bg-success'
    : 'bg-danger';
?>

<div
    class="upcoming-event-slide <?php echo $eventIndex===0 ? 'active' : ''; ?>"
    data-slide-seconds="<?php echo $eventSlideSeconds; ?>"
>

<div class="card shadow border-0 rounded-4 upcoming-event-card">

<div class="card-body">

<?php if($eventPhotoPath !== ''){ ?>

<img
    src="<?php echo htmlspecialchars($eventPhotoPath); ?>"
    alt="<?php echo htmlspecialchars($eventTitle); ?>"
    class="upcoming-event-photo"
    loading="lazy"
>

<?php } ?>

<div class="d-flex justify-content-between align-items-start gap-3">

<div style="min-width:0;">

<b class="upcoming-event-title">
    <?php echo htmlspecialchars($eventTitle); ?>
</b>

<br>

<small class="text-muted">
    <?php
    $eventTimestamp=strtotime($eventDate);
    echo $eventTimestamp
        ? htmlspecialchars(date('d F Y',$eventTimestamp))
        : htmlspecialchars($eventDate);
    ?>
</small>

</div>

<span class="badge <?php echo $eventStatusClass; ?> upcoming-event-status">
    <?php echo htmlspecialchars($eventStatus); ?>
</span>

</div>

</div>

</div>

</div>

<?php } ?>

</div>

<?php if(count($upcomingEvents)>1){ ?>
<div class="upcoming-events-dots" id="upcomingEventsDots" aria-label="Event slides">
<?php foreach($upcomingEvents as $dotIndex=>$dotEvent){ ?>
<button
    type="button"
    class="upcoming-events-dot <?php echo $dotIndex===0 ? 'active' : ''; ?>"
    data-slide-index="<?php echo $dotIndex; ?>"
    aria-label="Show event <?php echo $dotIndex+1; ?>"
></button>
<?php } ?>
</div>
<div class="upcoming-events-counter" id="upcomingEventsCounter">1 / <?php echo count($upcomingEvents); ?></div>
<?php } ?>

</div>

<?php } ?>
</div>
<!-- ==========================================
Dashboard Widgets
========================================== -->

<div class="section">

<div class="row">

<div class="col-6 mb-3">

<div class="card border-0 shadow rounded-4 text-center">

<div class="card-body">

<i class="fa-solid fa-bell fa-2x text-warning mb-2"></i>

<h4 id="pjmcDashboardNotificationWidgetCount" aria-live="polite"><?= $notifyCount === null ? '—' : $notifyCount ?></h4>

<small data-i18n="notification_unread_widget">Unread Notifications</small>

</div>

</div>

</div>

<div class="col-6 mb-3">

<a href="explore-universe.php"
   class="card border-0 shadow rounded-4 text-center h-100 text-decoration-none text-reset"
   aria-label="Explore Universe / दुनिया देखें / ब्रह्माण्डक सैर करू">

<div class="card-body d-flex flex-column align-items-center justify-content-center">

<i class="fa-solid fa-earth-americas fa-2x text-primary mb-2" aria-hidden="true"></i>

<h6 class="mb-1" data-i18n="explore_universe">Explore Universe</h6>

<small class="text-muted" data-i18n="universe_subtitle">Discover the planets</small>

</div>

</a>

</div>

<div class="col-6">

<div class="card border-0 shadow rounded-4 text-center">

<div class="card-body">

<i class="fa-solid fa-robot fa-2x text-primary mb-2"></i>

<h6 data-i18n="ai_teacher">AI Teacher</h6>

<a href="ai_teacher.php"

class="btn btn-sm btn-primary mt-2">

Open

</a>

</div>

</div>

</div>

<div class="col-6">

<div class="card border-0 shadow rounded-4 text-center h-100">

<div class="card-body">

<i class="fa-solid fa-graduation-cap fa-2x text-success mb-2"></i>

<h6>Free Full Course</h6>

<p class="small text-muted mb-2">Free online courses for students</p>

<a href="https://www.magnetbrains.com/" target="_blank" rel="noopener noreferrer"

class="btn btn-sm btn-success mt-1">

Explore Courses <i class="fa-solid fa-arrow-up-right-from-square ms-1"></i>

</a>

</div>

</div>

</div>

</div>

</div>

<!-- ==========================================
Quote
========================================== -->

<div class="section">

<div class="card border-0 shadow rounded-4 bg-primary text-white">

<div class="card-body">

<h5>
<span data-i18n="quote_day">🌟 Quote of the Day</span>
</h5>

<p class="mb-1">

<?php

if($quote){

    echo htmlspecialchars($quote['quote']);

}else{

    echo "Quote not available.";

}

?>

</p>

<?php if($quote && !empty($quote['quote_hindi'])){ ?>

<p class="mb-0">

<?php echo htmlspecialchars($quote['quote_hindi']); ?>

</p>

<?php } ?>

<?php if($quote && !empty($quote['author'])){ ?>

<small class="text-white">

</small>

<?php } ?>

<?php if($quote && !empty($quote['author'])){ ?>

<small class="text-white">

— <?php echo htmlspecialchars($quote['author']); ?>

</small>

<?php } ?>

<!-- Dashboard Suvichar trigger + hidden form modal -->
<div class="dashboard-suvichar-trigger-wrap">
    <button
        type="button"
        class="dashboard-suvichar-trigger"
        id="dashboardOpenSuvicharBtn"
        aria-controls="dashboardSuvicharModal"
        aria-expanded="false"
    >
        <i class="fa-solid fa-pen-to-square"></i>
        <span>📝 अपना सुविचार लिखें</span>
    </button>
</div>

<div
    class="dashboard-suvichar-modal"
    id="dashboardSuvicharModal"
    aria-hidden="true"
>
    <div class="dashboard-suvichar-modal-card" role="dialog" aria-modal="true" aria-labelledby="dashboardSuvicharModalTitle">
        <button
            type="button"
            class="dashboard-suvichar-modal-close"
            id="dashboardCloseSuvicharBtn"
            aria-label="Close"
        >&times;</button>

        <div class="dashboard-suvichar-modal-title" id="dashboardSuvicharModalTitle">
            <i class="fa-solid fa-pen-to-square"></i>
            <span>📝 अपना सुविचार लिखें</span>
        </div>

        <textarea
            id="dashboardSuvicharText"
            class="dashboard-suvichar-textarea"
            maxlength="1000"
            placeholder="अपना प्रेरणादायक सुविचार यहाँ लिखें..."
            aria-label="अपना सुविचार लिखें"
        ></textarea>

        <div class="dashboard-suvichar-footer">
            <span class="dashboard-suvichar-counter" id="dashboardSuvicharCounter">0/1000</span>
            <button
                type="button"
                class="dashboard-suvichar-submit"
                id="dashboardSubmitSuvicharBtn"
            >भेजें ✨</button>
        </div>

        <div
            class="dashboard-suvichar-message"
            id="dashboardSuvicharMessage"
            role="status"
            aria-live="polite"
        ></div>
    </div>
</div>

</div>

</div>

</div>

</div>


<!-- ==========================================
Common Fixed Bottom Navigation
========================================== -->

<?php
require_once __DIR__ . '/bottom_nav.php';
?>



<!-- =========================================================
     PREMIUM STUDENT PHOTO MODAL
     ========================================================= -->

<div
    class="photo-modal"
    id="photoModal"
    aria-hidden="true"
>

    <div
        class="photo-modal-card"
        role="dialog"
        aria-modal="true"
        aria-labelledby="photoModalTitle"
    >

        <button
            type="button"
            class="photo-modal-close"
            onclick="closePhotoModal()"
            aria-label="Close"
        >
            <i class="fa-solid fa-xmark"></i>
        </button>

        <div
            class="photo-modal-title"
            id="photoModalTitle"
        >
            Profile Photo
        </div>

        <div class="photo-glow-wrap">

            <img
                src="<?php echo htmlspecialchars($photo); ?>"
                class="photo-modal-image"
                id="modalStudentPhoto"
                alt="Student Photo"
            >

        </div>

        <div class="photo-modal-subtitle">
            अपनी profile photo को यहाँ manage करें
        </div>

        <div class="photo-actions">

            <button
                type="button"
                class="photo-action change"
                onclick="chooseNewPhoto()"
            >
                <i class="fa-solid fa-camera-rotate"></i>
                Change Photo
            </button>

            <button
                type="button"
                class="photo-action remove"
                onclick="openRemoveConfirmation()"
            >
                <i class="fa-solid fa-trash-can"></i>
                Remove Photo
            </button>

        </div>

    </div>

</div>




<!-- =========================================================
     FULL-SCREEN PROFILE PHOTO PREVIEW
     Uses the existing modalStudentPhoto image source.
     ========================================================= -->
<div
    id="profilePhotoFullscreen"
    class="profile-photo-fullscreen"
    aria-hidden="true"
    role="dialog"
    aria-modal="true"
    aria-label="Profile photo preview"
>
    <button
        type="button"
        id="profilePhotoFullscreenClose"
        class="profile-photo-fullscreen-close"
        aria-label="Close full-screen photo preview"
        title="Close"
    >
        <i class="fa-solid fa-xmark"></i>
    </button>

    <img
        id="profilePhotoFullscreenImg"
        class="profile-photo-fullscreen-img"
        src="<?php echo htmlspecialchars($photo); ?>"
        alt="Student Photo Preview"
    >
</div>


<div
    id="photoToast"
    class="photo-toast"
    role="alert"
>
    <i class="fa-solid fa-circle-exclamation"></i>
    <span id="photoToastText"></span>
</div>

<!-- Hidden Change Photo Form -->

<form
    id="photoChangeForm"
    method="POST"
    enctype="multipart/form-data"
    action=""
>

    <input
        type="hidden"
        name="photo_action"
        value="change"
    >

    <input
        type="hidden"
        name="photo_csrf"
        value="<?php echo htmlspecialchars($photoCsrf); ?>"
    >

    <input
        type="file"
        name="student_photo"
        id="studentPhotoInput"
        accept="image/jpeg,image/png,image/webp"
    >

</form>



<!-- =========================================================
     PHOTO EDITOR
     File is NOT uploaded here. The edited File is attached
     to the existing photoChangeForm only after Apply.
     ========================================================= -->
<div
    class="photo-editor-modal"
    id="photoEditorModal"
    aria-hidden="true"
>
    <div
        class="photo-editor-card"
        role="dialog"
        aria-modal="true"
        aria-labelledby="photoEditorTitle"
    >
        <div class="photo-editor-head">
            <div class="photo-editor-title-wrap">
                <div class="photo-editor-title" id="photoEditorTitle">Edit Photo</div>
                <div class="photo-editor-subtitle">Crop • Rotate • Zoom • Filters</div>
            </div>

            <button
                type="button"
                class="photo-editor-close"
                onclick="cancelPhotoEditor()"
                aria-label="Close photo editor"
            >
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="photo-editor-stage-wrap">
            <div class="photo-editor-stage">
                <canvas
                    id="photoEditorCanvas"
                    width="720"
                    height="720"
                    aria-label="Photo editing area"
                ></canvas>

                <div class="photo-editor-crop-badge">
                    <i class="fa-solid fa-crop-simple"></i>
                    1:1 Crop
                </div>
            </div>
        </div>

        <div class="photo-editor-hint">
            Photo को drag करके position करें • Pinch / slider से zoom करें
        </div>

        <div class="photo-editor-tools">
            <button type="button" class="photo-editor-tool" onclick="photoEditorRotate(-90)">
                <i class="fa-solid fa-rotate-left"></i> Rotate
            </button>

            <button type="button" class="photo-editor-tool" onclick="photoEditorRotate(90)">
                <i class="fa-solid fa-rotate-right"></i> Rotate
            </button>

            <button type="button" class="photo-editor-tool" onclick="photoEditorReset()">
                <i class="fa-solid fa-arrow-rotate-left"></i> Reset
            </button>

            <button type="button" class="photo-editor-tool" onclick="photoEditorCenterCrop()">
                <i class="fa-solid fa-crop-simple"></i> Crop 1:1
            </button>
        </div>

        <div class="photo-editor-zoom">
            <div class="photo-editor-zoom-row">
                <button
                    type="button"
                    class="photo-editor-zoom-btn"
                    onclick="photoEditorSetZoom(photoEditorState.zoom - .08)"
                    aria-label="Zoom out"
                >
                    <i class="fa-solid fa-minus"></i>
                </button>

                <input
                    id="photoEditorZoomRange"
                    class="photo-editor-zoom-range"
                    type="range"
                    min="1"
                    max="3"
                    step=".01"
                    value="1"
                    aria-label="Zoom"
                    oninput="photoEditorSetZoom(parseFloat(this.value))"
                >

                <button
                    type="button"
                    class="photo-editor-zoom-btn"
                    onclick="photoEditorSetZoom(photoEditorState.zoom + .08)"
                    aria-label="Zoom in"
                >
                    <i class="fa-solid fa-plus"></i>
                </button>

                <span class="photo-editor-zoom-label" id="photoEditorZoomLabel">100%</span>
            </div>
        </div>

        <div class="photo-filter-title">Filters</div>

        <div
            class="photo-filter-scroller"
            id="photoFilterScroller"
            aria-label="Photo filters"
        >
            <button type="button" class="photo-filter-btn active" data-filter="normal" onclick="photoEditorSetFilter('normal')">
                <canvas class="photo-filter-thumb" id="filterThumbNormal" width="108" height="108"></canvas>
                <span class="photo-filter-name">Normal</span>
            </button>

            <button type="button" class="photo-filter-btn" data-filter="bright" onclick="photoEditorSetFilter('bright')">
                <canvas class="photo-filter-thumb" id="filterThumbBright" width="108" height="108"></canvas>
                <span class="photo-filter-name">Bright</span>
            </button>

            <button type="button" class="photo-filter-btn" data-filter="bw" onclick="photoEditorSetFilter('bw')">
                <canvas class="photo-filter-thumb" id="filterThumbBw" width="108" height="108"></canvas>
                <span class="photo-filter-name">B&amp;W</span>
            </button>

            <button type="button" class="photo-filter-btn" data-filter="vintage" onclick="photoEditorSetFilter('vintage')">
                <canvas class="photo-filter-thumb" id="filterThumbVintage" width="108" height="108"></canvas>
                <span class="photo-filter-name">Vintage</span>
            </button>

            <button type="button" class="photo-filter-btn" data-filter="warm" onclick="photoEditorSetFilter('warm')">
                <canvas class="photo-filter-thumb" id="filterThumbWarm" width="108" height="108"></canvas>
                <span class="photo-filter-name">Warm</span>
            </button>

            <button type="button" class="photo-filter-btn" data-filter="cool" onclick="photoEditorSetFilter('cool')">
                <canvas class="photo-filter-thumb" id="filterThumbCool" width="108" height="108"></canvas>
                <span class="photo-filter-name">Cool</span>
            </button>

            <button type="button" class="photo-filter-btn" data-filter="fresh" onclick="photoEditorSetFilter('fresh')">
                <canvas class="photo-filter-thumb" id="filterThumbFresh" width="108" height="108"></canvas>
                <span class="photo-filter-name">Fresh</span>
            </button>

            <button type="button" class="photo-filter-btn" data-filter="soft" onclick="photoEditorSetFilter('soft')">
                <canvas class="photo-filter-thumb" id="filterThumbSoft" width="108" height="108"></canvas>
                <span class="photo-filter-name">Soft</span>
            </button>
        </div>

        <div class="photo-editor-actions">
            <button
                type="button"
                class="photo-editor-action cancel"
                onclick="cancelPhotoEditor()"
            >
                Cancel
            </button>

            <button
                type="button"
                class="photo-editor-action apply"
                id="photoEditorApplyBtn"
                onclick="applyPhotoEditor()"
            >
                <i class="fa-solid fa-check"></i>
                Apply / Done
            </button>
        </div>

        <div class="photo-editor-busy" id="photoEditorBusy" aria-hidden="true">
            <div class="photo-editor-busy-inner">
                <span class="photo-editor-spinner"></span>
                <span>Photo तैयार की जा रही है...</span>
            </div>
        </div>
    </div>
</div>

<!-- =========================================================
     PREMIUM CHANGE CONFIRMATION
     ========================================================= -->

<div
    class="confirm-modal"
    id="changeConfirmModal"
    aria-hidden="true"
>

    <div class="confirm-card">

        <div class="confirm-icon change">

            <i class="fa-solid fa-camera"></i>

        </div>

        <div class="confirm-title">
            Photo Change करें?
        </div>

        <div class="confirm-text">
            क्या आप चुनी हुई नई photo को
            अपनी profile photo बनाना चाहते हैं?
        </div>

        <div class="confirm-actions">

            <button
                type="button"
                class="confirm-btn cancel"
                onclick="closeChangeConfirmation()"
            >
                Cancel
            </button>

            <button
                type="button"
                class="confirm-btn primary"
                onclick="confirmChangePhoto()"
            >
                <i class="fa-solid fa-check"></i>
                Change
            </button>

        </div>

    </div>

</div>


<!-- =========================================================
     PREMIUM REMOVE CONFIRMATION
     ========================================================= -->

<div
    class="confirm-modal"
    id="removeConfirmModal"
    aria-hidden="true"
>

    <div class="confirm-card">

        <div class="confirm-icon remove">

            <i class="fa-solid fa-trash-can"></i>

        </div>

        <div class="confirm-title">
            Photo Remove करें?
        </div>

        <div class="confirm-text">
            क्या आप अपनी current profile photo हटाना चाहते हैं?
            <br>
            Photo हटाने के बाद default photo दिखाई जाएगी।
        </div>

        <div class="confirm-actions">

            <button
                type="button"
                class="confirm-btn cancel"
                onclick="closeRemoveConfirmation()"
            >
                Cancel
            </button>

            <button
                type="button"
                class="confirm-btn danger"
                onclick="confirmRemovePhoto()"
            >
                <i class="fa-solid fa-trash"></i>
                Remove
            </button>

        </div>

    </div>

</div>


<!-- Hidden Remove Form -->

<form
    id="photoRemoveForm"
    method="POST"
    action=""
>

    <input
        type="hidden"
        name="photo_action"
        value="remove"
    >

    <input
        type="hidden"
        name="photo_csrf"
        value="<?php echo htmlspecialchars($photoCsrf); ?>"
    >

</form>

<!-- Daily Suvichar Modal -->

<div class="modal fade" id="suvicharModal" tabindex="-1" aria-labelledby="suvicharModalLabel" aria-hidden="true">
<div class="modal-dialog modal-dialog-centered suvichar-modal-dialog">
<div class="modal-content suvichar-modal-content">
<img class="suvichar-bg-image" src="<?php echo htmlspecialchars($suvicharBgUrl); ?>" alt="" aria-hidden="true" onerror="this.style.display='none'">
<div class="suvichar-header">
<div class="suvichar-brand">
<div class="suvichar-brand-mark">PJ</div>
<div><div class="suvichar-brand-title">PJMC</div><div class="suvichar-brand-sub">LEARN &nbsp;|&nbsp; GROW &nbsp;|&nbsp; SUCCEED</div></div>
</div>
<div class="suvichar-date">
<span class="suvichar-date-label">आज की तारीख</span>
<span class="suvichar-date-main"><?php echo htmlspecialchars($todayDateText); ?></span>
<span class="suvichar-date-day"><?php echo htmlspecialchars($todayDayText); ?></span>
</div>
<button type="button" class="suvichar-close" data-bs-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
</div>
<div class="suvichar-body">
<div class="suvichar-hero">
<div class="suvichar-student-photo-wrap"><img class="suvichar-student-photo" src="<?php echo htmlspecialchars($photo); ?>" alt="Student Photo"></div>
<div class="suvichar-good-morning"><?php echo htmlspecialchars($suvicharGreetingText); ?></div>
<div class="suvichar-dear-student">Dear <?php echo htmlspecialchars(trim((string)($student['student_name'] ?? 'Student'))); ?></div>
<div class="suvichar-tagline">एक नई शुरुआत, एक बेहतर कल</div>
</div>
<div class="suvichar-card">
<div class="suvichar-card-label" id="suvicharModalLabel">✨ आज का सुविचार</div>
<div class="suvichar-text">
<?php
if($quote){
    $popupQuoteText=!empty($quote['quote_hindi']) ? $quote['quote_hindi'] : $quote['quote'];
    echo htmlspecialchars($popupQuoteText);
}else{
    echo 'आज का सुविचार उपलब्ध नहीं है।';
}
?>
</div>
<?php if($quote && !empty($quote['author'])){ ?><div class="suvichar-author">— <?php echo htmlspecialchars($quote['author']); ?></div><?php } ?>
</div>
</div>
<div class="suvichar-footer">
<div class="suvichar-actions">
<button type="button" class="suvichar-btn suvichar-btn-secondary" id="openSuvicharForm">📝 अपना सुविचार लिखें</button>
<button type="button" class="suvichar-btn suvichar-btn-primary" data-bs-dismiss="modal">बहुत सुंदर👍</button>
</div>
<div class="suvichar-form" id="suvicharFormBox">
<textarea id="suvicharText" maxlength="1000" placeholder="अपना प्रेरणादायक सुविचार यहाँ लिखें..."></textarea>
<div class="suvichar-form-row"><button type="button" class="suvichar-btn suvichar-btn-primary" id="submitSuvicharBtn">भेजें ✨</button><button type="button" class="suvichar-btn suvichar-btn-secondary" id="cancelSuvicharBtn">रद्द करें</button></div>
<div class="suvichar-form-message" id="suvicharFormMessage"></div>
</div>
<div class="suvichar-family-note">PJMC परिवार की ओर से आपका दिन शुभ हो! 🌿</div>
</div>
</div></div></div>

<!-- Offer Modal -->

<div class="modal fade" id="offerModal" tabindex="-1">

<div class="modal-dialog modal-dialog-centered modal-lg">

<div class="modal-content offer-modal-content">

<div class="modal-header bg-primary text-white">

<h5 class="modal-title">
🎉 विशेष ऑफर
</h5>

<button
type="button"
class="btn-close"
data-bs-dismiss="modal">
</button>

</div>

<div class="modal-body text-center">

<img
src="../uploads/posters/invite_offer.jpg"
class="img-fluid rounded"
alt="Offer">

</div>

<div class="modal-footer">

<button
type="button"
class="btn btn-primary w-100"
data-bs-dismiss="modal">

समझ गया 👍

</button>

</div>

</div>

</div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
function toggleFeeDue(button){

    const row=button.closest(".fee-status-row");

    if(!row) return;

    const hiddenAmount=
        row.querySelector(".fee-hidden-amount");

    const icon=
        button.querySelector("i");

    const statusText=
        row.querySelector(".text-danger");

    if(!hiddenAmount) return;

    if(hiddenAmount.style.display==="none" ||
       hiddenAmount.style.display===""){

        hiddenAmount.style.display="inline";

        if(statusText){
            statusText.textContent=
                "Due • ";
        }

        if(icon){
            icon.className=
                "fa-solid fa-eye-slash";
        }

        button.setAttribute(
            "aria-label",
            "Hide due amount"
        );

        button.setAttribute(
            "title",
            "Hide Due"
        );

    }else{

        hiddenAmount.style.display="none";

        if(statusText){
            statusText.textContent=
                "Due • ₹***";
        }

        if(icon){
            icon.className=
                "fa-solid fa-eye";
        }

        button.setAttribute(
            "aria-label",
            "Show due amount"
        );

        button.setAttribute(
            "title",
            "Show Due"
        );
    }
}

</script>

<script>
/* =========================================================
   PREMIUM STUDENT PHOTO SYSTEM + CLIENT PHOTO EDITOR
   ========================================================= */

const photoModal =
    document.getElementById("photoModal");

/* New full-screen preview — does not replace or hide the existing photo modal. */
const profilePhotoFullscreen =
    document.getElementById("profilePhotoFullscreen");

const profilePhotoFullscreenImg =
    document.getElementById("profilePhotoFullscreenImg");

const profilePhotoFullscreenClose =
    document.getElementById("profilePhotoFullscreenClose");

const modalStudentPhoto =
    document.getElementById("modalStudentPhoto");

const changeConfirmModal =
    document.getElementById("changeConfirmModal");

const removeConfirmModal =
    document.getElementById("removeConfirmModal");

const photoEditorModal =
    document.getElementById("photoEditorModal");

const photoInput =
    document.getElementById("studentPhotoInput");

const photoChangeForm =
    document.getElementById("photoChangeForm");

const photoRemoveForm =
    document.getElementById("photoRemoveForm");

const photoEditorCanvas =
    document.getElementById("photoEditorCanvas");

const photoEditorZoomRange =
    document.getElementById("photoEditorZoomRange");

const photoEditorZoomLabel =
    document.getElementById("photoEditorZoomLabel");

const photoEditorBusy =
    document.getElementById("photoEditorBusy");

const photoEditorApplyBtn =
    document.getElementById("photoEditorApplyBtn");


function showModal(modal){
    if(!modal) return;

    modal.style.display = "flex";
    modal.setAttribute("aria-hidden","false");

    requestAnimationFrame(function(){
        modal.classList.add("show");
    });
}


function hideModal(modal){
    if(!modal) return;

    modal.classList.remove("show");
    modal.setAttribute("aria-hidden","true");

    setTimeout(function(){
        if(!modal.classList.contains("show")){
            modal.style.display = "none";
        }
    },250);
}


function showPhotoError(message){
    const toast =
        document.getElementById("photoToast");

    const text =
        document.getElementById("photoToastText");

    if(!toast || !text) return;

    text.textContent = message;
    toast.classList.add("show");

    clearTimeout(window.photoToastTimer);

    window.photoToastTimer =
        setTimeout(function(){
            toast.classList.remove("show");
        },3000);
}


/* =========================================================
   Existing Photo Modal + Android/WebView Back handling
   ========================================================= */

/*
 * Photo UI owns two temporary browser-history states:
 *
 * Dashboard -> Photo Frame -> Fullscreen Photo
 *
 * Android/WebView Back therefore works as:
 * Fullscreen -> Photo Frame -> Dashboard
 *
 * Nothing else in the dashboard navigation/history is changed.
 */

function isPhotoModalHistoryState(){
    return !!(
        history.state &&
        history.state.pjmcPhotoModal === true
    );
}

function isPhotoFullscreenHistoryState(){
    return !!(
        history.state &&
        history.state.pjmcPhotoFullscreen === true
    );
}

function openPhotoModal(){
    if(!photoModal){
        return;
    }

    showModal(photoModal);

    /* Add only one temporary history entry for the photo frame. */
    if(!isPhotoModalHistoryState() && !isPhotoFullscreenHistoryState()){
        history.pushState(
            {
                ...(history.state || {}),
                pjmcPhotoModal: true,
                pjmcPhotoFullscreen: false
            },
            document.title,
            window.location.href
        );
    }
}

function hidePhotoModalOnly(){
    hideModal(photoModal);
}

function closePhotoModal(){
    if(!photoModal){
        return;
    }

    /*
     * If the visible frame owns the temporary history state,
     * go back one history step. popstate below performs the
     * actual visual close and keeps the Dashboard open.
     */
    if(isPhotoModalHistoryState()){
        history.back();
        return;
    }

    hidePhotoModalOnly();
}


/* =========================================================
   Full-Screen Profile Photo Preview
   Android/WebView Back closes fullscreen first, returning to
   the existing Photo Frame instead of leaving the Dashboard.
   ========================================================= */

function hideProfilePhotoFullscreenOnly(){
    if(!profilePhotoFullscreen){
        return;
    }

    profilePhotoFullscreen.classList.remove("show");
    profilePhotoFullscreen.setAttribute("aria-hidden","true");

    setTimeout(function(){
        if(!profilePhotoFullscreen.classList.contains("show")){
            profilePhotoFullscreen.style.display = "none";
        }
    },230);
}

function openProfilePhotoFullscreen(){
    if(!profilePhotoFullscreen || !modalStudentPhoto){
        return;
    }

    const source =
        modalStudentPhoto.currentSrc ||
        modalStudentPhoto.getAttribute("src") ||
        "";

    if(!source){
        return;
    }

    if(profilePhotoFullscreenImg){
        profilePhotoFullscreenImg.src = source;
    }

    profilePhotoFullscreen.style.display = "flex";
    profilePhotoFullscreen.setAttribute("aria-hidden","false");

    requestAnimationFrame(function(){
        profilePhotoFullscreen.classList.add("show");
    });

    /* Add one nested temporary history state for fullscreen. */
    if(!isPhotoFullscreenHistoryState()){
        history.pushState(
            {
                ...(history.state || {}),
                pjmcPhotoModal: true,
                pjmcPhotoFullscreen: true
            },
            document.title,
            window.location.href
        );
    }
}

function closeProfilePhotoFullscreen(){
    if(!profilePhotoFullscreen){
        return;
    }

    /*
     * Back out of fullscreen's history state. The popstate
     * handler below will close fullscreen and reveal the frame.
     */
    if(isPhotoFullscreenHistoryState()){
        history.back();
        return;
    }

    hideProfilePhotoFullscreenOnly();
}


/* =========================================================
   Android / Browser Back router for the two photo layers
   ========================================================= */
window.addEventListener(
    "popstate",
    function(event){
        const state = event.state || {};

        /*
         * Back from fullscreen lands on the Photo Frame state.
         * Close only fullscreen; keep the frame visible.
         */
        if(
            state.pjmcPhotoModal === true &&
            state.pjmcPhotoFullscreen !== true
        ){
            hideProfilePhotoFullscreenOnly();
            return;
        }

        /*
         * Back from the Photo Frame lands on the normal Dashboard
         * history state. Close the frame; do not navigate away.
         */
        if(
            state.pjmcPhotoModal !== true &&
            photoModal &&
            photoModal.classList.contains("show")
        ){
            hideProfilePhotoFullscreenOnly();
            hidePhotoModalOnly();
            return;
        }

        /* Safety: if fullscreen is still visible for any reason,
           Back closes it before normal page navigation can happen. */
        if(
            profilePhotoFullscreen &&
            profilePhotoFullscreen.classList.contains("show") &&
            state.pjmcPhotoFullscreen !== true
        ){
            hideProfilePhotoFullscreenOnly();
        }
    }
);


/* The existing circular image inside the existing photo modal is the trigger. */
if(modalStudentPhoto){
    modalStudentPhoto.addEventListener(
        "click",
        function(event){
            event.preventDefault();
            event.stopPropagation();
            openProfilePhotoFullscreen();
        }
    );
}

if(profilePhotoFullscreenClose){
    profilePhotoFullscreenClose.addEventListener(
        "click",
        function(event){
            event.preventDefault();
            event.stopPropagation();
            closeProfilePhotoFullscreen();
        }
    );
}

/* Clicking only the dark overlay closes the preview. Clicking the photo does not. */
if(profilePhotoFullscreen){
    profilePhotoFullscreen.addEventListener(
        "click",
        function(event){
            if(event.target === profilePhotoFullscreen){
                closeProfilePhotoFullscreen();
            }
        }
    );
}

function chooseNewPhoto(){
    if (window.pjmcPhotoActionBlocked && window.pjmcPhotoActionBlocked()) {
        return;
    }
    if(photoModal){
        closePhotoModal();
    }

    setTimeout(function(){
        if(photoInput){
            photoInput.click();
        }
    },180);
}


/* =========================================================
   Photo Editor State
   ========================================================= */

const PHOTO_EDITOR_MAX_DIM = 1600;
const PHOTO_EDITOR_EXPORT_DIM = 1200;
const PHOTO_EDITOR_MAX_FILE_BYTES = 5 * 1024 * 1024;

const PHOTO_FILTERS = {
    normal: {
        label: "Normal",
        css: "none"
    },
    bright: {
        label: "Bright",
        css: "brightness(1.12) contrast(1.04) saturate(1.08)"
    },
    bw: {
        label: "B&W",
        css: "grayscale(1) contrast(1.08)"
    },
    vintage: {
        label: "Vintage",
        css: "sepia(.38) saturate(.88) contrast(1.06) brightness(1.03)"
    },
    warm: {
        label: "Warm",
        css: "sepia(.14) saturate(1.18) hue-rotate(-8deg) brightness(1.04)"
    },
    cool: {
        label: "Cool",
        css: "saturate(.96) hue-rotate(11deg) brightness(1.03) contrast(1.03)"
    },
    fresh: {
        label: "Fresh",
        css: "brightness(1.06) contrast(1.06) saturate(1.18)"
    },
    soft: {
        label: "Soft",
        css: "brightness(1.05) contrast(.93) saturate(.92)"
    }
};


const photoEditorState = {
    sourceCanvas: null,
    imageWidth: 0,
    imageHeight: 0,
    zoom: 1,
    rotation: 0,
    offsetX: 0,
    offsetY: 0,
    filter: "normal",
    activeFile: null,
    dragPointers: new Map(),
    dragStartX: 0,
    dragStartY: 0,
    dragStartOffsetX: 0,
    dragStartOffsetY: 0,
    pinchStartDistance: 0,
    pinchStartZoom: 1,
    objectUrl: null,
    opened: false
};


function photoEditorGetContext(){
    if(!photoEditorCanvas) return null;
    const ctx = photoEditorCanvas.getContext("2d");
    if(!ctx) return null;
    return ctx;
}


function photoEditorClampZoom(value){
    return Math.min(3,Math.max(1,Number(value) || 1));
}


function photoEditorSetZoom(value){
    photoEditorState.zoom = photoEditorClampZoom(value);

    if(photoEditorZoomRange){
        photoEditorZoomRange.value = String(photoEditorState.zoom);
    }

    if(photoEditorZoomLabel){
        photoEditorZoomLabel.textContent =
            Math.round(photoEditorState.zoom * 100) + "%";
    }

    photoEditorRender();
}


function photoEditorSetFilter(filterName){
    if(!PHOTO_FILTERS[filterName]) return;

    photoEditorState.filter = filterName;

    document.querySelectorAll(".photo-filter-btn").forEach(function(btn){
        btn.classList.toggle(
            "active",
            btn.dataset.filter === filterName
        );
    });

    photoEditorRender();
}


function photoEditorRotate(degrees){
    photoEditorState.rotation =
        (photoEditorState.rotation + degrees) % 360;

    if(photoEditorState.rotation < 0){
        photoEditorState.rotation += 360;
    }

    photoEditorRender();
}


function photoEditorCenterCrop(){
    photoEditorState.offsetX = 0;
    photoEditorState.offsetY = 0;
    photoEditorState.zoom = 1;

    if(photoEditorZoomRange){
        photoEditorZoomRange.value = "1";
    }

    if(photoEditorZoomLabel){
        photoEditorZoomLabel.textContent = "100%";
    }

    photoEditorRender();
}


function photoEditorReset(){
    photoEditorState.rotation = 0;
    photoEditorState.offsetX = 0;
    photoEditorState.offsetY = 0;
    photoEditorState.zoom = 1;
    photoEditorState.filter = "normal";

    if(photoEditorZoomRange){
        photoEditorZoomRange.value = "1";
    }

    if(photoEditorZoomLabel){
        photoEditorZoomLabel.textContent = "100%";
    }

    document.querySelectorAll(".photo-filter-btn").forEach(function(btn){
        btn.classList.toggle(
            "active",
            btn.dataset.filter === "normal"
        );
    });

    photoEditorRender();
}


/* =========================================================
   EXIF Orientation
   ========================================================= */

async function photoReadExifOrientation(file){
    if(!file || file.type !== "image/jpeg"){
        return 1;
    }

    try{
        const buffer = await file.arrayBuffer();
        const view = new DataView(buffer);

        if(view.getUint16(0,false) !== 0xFFD8){
            return 1;
        }

        let offset = 2;

        while(offset + 4 < view.byteLength){
            if(view.getUint8(offset) !== 0xFF){
                offset++;
                continue;
            }

            const marker = view.getUint8(offset + 1);

            if(marker === 0xD9 || marker === 0xDA){
                break;
            }

            const segmentLength = view.getUint16(offset + 2,false);

            if(segmentLength < 2){
                break;
            }

            if(
                marker === 0xE1 &&
                offset + 4 + segmentLength <= view.byteLength
            ){
                const exifStart = offset + 4;

                if(
                    view.getUint8(exifStart) === 0x45 &&
                    view.getUint8(exifStart + 1) === 0x78 &&
                    view.getUint8(exifStart + 2) === 0x69 &&
                    view.getUint8(exifStart + 3) === 0x66 &&
                    view.getUint8(exifStart + 4) === 0x00 &&
                    view.getUint8(exifStart + 5) === 0x00
                ){
                    const tiffStart = exifStart + 6;

                    const little =
                        view.getUint16(tiffStart, false) === 0x4949;

                    const tiffMagic =
                        view.getUint16(tiffStart + 2, little);

                    if(tiffMagic !== 0x002A){
                        return 1;
                    }

                    const firstIfdOffset =
                        view.getUint32(tiffStart + 4, little);

                    const ifdStart =
                        tiffStart + firstIfdOffset;

                    if(ifdStart + 2 > view.byteLength){
                        return 1;
                    }

                    const entries =
                        view.getUint16(ifdStart,little);

                    for(let i=0;i<entries;i++){
                        const entry = ifdStart + 2 + (i * 12);

                        if(entry + 12 > view.byteLength){
                            break;
                        }

                        const tag =
                            view.getUint16(entry,little);

                        if(tag !== 0x0112){
                            continue;
                        }

                        const type =
                            view.getUint16(entry + 2,little);

                        const count =
                            view.getUint32(entry + 4,little);

                        if(type === 3 && count >= 1){
                            let orientation;

                            if(little){
                                orientation =
                                    view.getUint16(entry + 8,true);
                            }else{
                                orientation =
                                    view.getUint16(entry + 8,false);
                            }

                            if(orientation >= 1 && orientation <= 8){
                                return orientation;
                            }
                        }

                        return 1;
                    }
                }
            }

            offset += 2 + segmentLength;
        }
    }catch(error){
        /* Orientation metadata is optional; normal image decode continues. */
    }

    return 1;
}


function photoDrawOrientedImage(sourceImage,orientation){
    const rawWidth =
        sourceImage.naturalWidth ||
        sourceImage.videoWidth ||
        sourceImage.width;

    const rawHeight =
        sourceImage.naturalHeight ||
        sourceImage.videoHeight ||
        sourceImage.height;

    const swap =
        orientation >= 5 &&
        orientation <= 8;

    const orientedWidth =
        swap ? rawHeight : rawWidth;

    const orientedHeight =
        swap ? rawWidth : rawHeight;

    const scale =
        Math.min(
            1,
            PHOTO_EDITOR_MAX_DIM /
            Math.max(orientedWidth,orientedHeight)
        );

    const outputWidth =
        Math.max(1,Math.round(orientedWidth * scale));

    const outputHeight =
        Math.max(1,Math.round(orientedHeight * scale));

    const sourceCanvas =
        document.createElement("canvas");

    sourceCanvas.width = outputWidth;
    sourceCanvas.height = outputHeight;

    const ctx =
        sourceCanvas.getContext("2d");

    if(!ctx){
        throw new Error("Browser canvas उपलब्ध नहीं है।");
    }

    ctx.save();

    const sx = scale;
    const sy = scale;

    switch(orientation){
        case 2:
            ctx.translate(outputWidth,0);
            ctx.scale(-1,1);
            ctx.scale(sx,sy);
            break;

        case 3:
            ctx.translate(outputWidth,outputHeight);
            ctx.rotate(Math.PI);
            ctx.scale(sx,sy);
            break;

        case 4:
            ctx.translate(0,outputHeight);
            ctx.scale(1,-1);
            ctx.scale(sx,sy);
            break;

        case 5:
            ctx.rotate(Math.PI / 2);
            ctx.scale(1,-1);
            ctx.translate(0,-rawHeight * scale);
            ctx.scale(sx,sy);
            break;

        case 6:
            ctx.translate(outputWidth,0);
            ctx.rotate(Math.PI / 2);
            ctx.scale(sx,sy);
            break;

        case 7:
            ctx.translate(outputWidth,0);
            ctx.rotate(Math.PI / 2);
            ctx.scale(-1,1);
            ctx.scale(sx,sy);
            break;

        case 8:
            ctx.translate(0,outputHeight);
            ctx.rotate(-Math.PI / 2);
            ctx.scale(sx,sy);
            break;

        default:
            ctx.scale(sx,sy);
            break;
    }

    ctx.drawImage(sourceImage,0,0,rawWidth,rawHeight);
    ctx.restore();

    return sourceCanvas;
}


/* =========================================================
   Working image preparation
   ========================================================= */

async function photoPrepareWorkingCanvas(file){
    const orientation =
        await photoReadExifOrientation(file);

    const objectUrl =
        URL.createObjectURL(file);

    photoEditorState.objectUrl = objectUrl;

    try{
        const image =
            await new Promise(function(resolve,reject){
                const img = new Image();

                img.onload = function(){
                    resolve(img);
                };

                img.onerror = function(){
                    reject(
                        new Error("Photo खुल नहीं सकी।")
                    );
                };

                img.src = objectUrl;
            });

        return photoDrawOrientedImage(
            image,
            orientation
        );
    }finally{
        URL.revokeObjectURL(objectUrl);
        photoEditorState.objectUrl = null;
    }
}


/* =========================================================
   Rendering
   ========================================================= */

function photoEditorClampOffsets(size){
    const source = photoEditorState.sourceCanvas;

    if(!source){
        return;
    }

    const baseScale =
        Math.max(
            size / source.width,
            size / source.height
        );

    const drawScale =
        baseScale * photoEditorState.zoom;

    const drawWidth =
        source.width * drawScale;

    const drawHeight =
        source.height * drawScale;

    const rotatedQuarterTurn =
        photoEditorState.rotation === 90 ||
        photoEditorState.rotation === 270;

    const visibleWidth =
        rotatedQuarterTurn ? drawHeight : drawWidth;

    const visibleHeight =
        rotatedQuarterTurn ? drawWidth : drawHeight;

    const maxX =
        Math.max(
            0,
            (visibleWidth - size) / 2
        );

    const maxY =
        Math.max(
            0,
            (visibleHeight - size) / 2
        );

    photoEditorState.offsetX =
        Math.min(
            maxX,
            Math.max(-maxX,photoEditorState.offsetX)
        );

    photoEditorState.offsetY =
        Math.min(
            maxY,
            Math.max(-maxY,photoEditorState.offsetY)
        );
}


function photoEditorDrawToContext(ctx,size,drawFrame){
    const source = photoEditorState.sourceCanvas;

    if(!ctx || !source){
        return;
    }

    photoEditorClampOffsets(size);

    if(drawFrame){
        ctx.clearRect(0,0,size,size);
        ctx.fillStyle = "#101827";
        ctx.fillRect(0,0,size,size);
    }

    const sourceWidth = source.width;
    const sourceHeight = source.height;

    const baseScale =
        Math.max(
            size / sourceWidth,
            size / sourceHeight
        );

    const drawScale =
        baseScale * photoEditorState.zoom;

    const drawWidth =
        sourceWidth * drawScale;

    const drawHeight =
        sourceHeight * drawScale;

    const centerX =
        size / 2 +
        photoEditorState.offsetX * (size / photoEditorCanvas.width);

    const centerY =
        size / 2 +
        photoEditorState.offsetY * (size / photoEditorCanvas.height);

    ctx.save();

    const filter =
        PHOTO_FILTERS[photoEditorState.filter]?.css ||
        "none";

    try{
        ctx.filter = filter;
    }catch(e){
        /* Older WebViews that ignore canvas filter still show the photo. */
    }

    ctx.translate(centerX,centerY);
    ctx.rotate(
        photoEditorState.rotation *
        Math.PI / 180
    );

    ctx.drawImage(
        source,
        -drawWidth / 2,
        -drawHeight / 2,
        drawWidth,
        drawHeight
    );

    ctx.restore();

    if(drawFrame){
        ctx.save();
        ctx.globalAlpha = .10;
        ctx.strokeStyle = "#ffffff";
        ctx.lineWidth = 2;
        ctx.strokeRect(1,1,size-2,size-2);
        ctx.restore();
    }
}


function photoEditorRender(){
    const ctx = photoEditorGetContext();

    if(
        !ctx ||
        !photoEditorState.sourceCanvas
    ){
        return;
    }

    photoEditorDrawToContext(
        ctx,
        photoEditorCanvas.width,
        true
    );
}


/* =========================================================
   Filter thumbnails
   ========================================================= */

function photoEditorRenderFilterThumbs(){
    if(!photoEditorState.sourceCanvas){
        return;
    }

    const source = photoEditorState.sourceCanvas;

    Object.keys(PHOTO_FILTERS).forEach(function(filterName){
        const canvas =
            document.getElementById(
                "filterThumb" +
                (
                    filterName === "bw"
                        ? "Bw"
                        : filterName.charAt(0).toUpperCase() +
                          filterName.slice(1)
                )
            );

        if(!canvas) return;

        const ctx =
            canvas.getContext("2d");

        if(!ctx) return;

        const size = canvas.width;

        ctx.clearRect(0,0,size,size);
        ctx.fillStyle = "#eef2f6";
        ctx.fillRect(0,0,size,size);

        try{
            ctx.filter =
                PHOTO_FILTERS[filterName].css;
        }catch(e){}

        const scale =
            Math.max(
                size / source.width,
                size / source.height
            );

        const width =
            source.width * scale;

        const height =
            source.height * scale;

        ctx.drawImage(
            source,
            (size-width)/2,
            (size-height)/2,
            width,
            height
        );

        ctx.filter = "none";
    });
}


/* =========================================================
   Pointer / touch interactions
   ========================================================= */

function photoPointerDistance(){
    const points =
        Array.from(
            photoEditorState.dragPointers.values()
        );

    if(points.length < 2){
        return 0;
    }

    const a = points[0];
    const b = points[1];

    return Math.hypot(
        a.x-b.x,
        a.y-b.y
    );
}


function photoPointerCenter(){
    const points =
        Array.from(
            photoEditorState.dragPointers.values()
        );

    if(points.length < 2){
        return null;
    }

    return {
        x:(points[0].x + points[1].x)/2,
        y:(points[0].y + points[1].y)/2
    };
}


if(photoEditorCanvas){

    photoEditorCanvas.addEventListener(
        "pointerdown",
        function(event){
            event.preventDefault();

            try{
                photoEditorCanvas.setPointerCapture(
                    event.pointerId
                );
            }catch(e){}

            photoEditorState.dragPointers.set(
                event.pointerId,
                {
                    x:event.clientX,
                    y:event.clientY
                }
            );

            if(
                photoEditorState.dragPointers.size === 1
            ){
                photoEditorState.dragStartX =
                    event.clientX;

                photoEditorState.dragStartY =
                    event.clientY;

                photoEditorState.dragStartOffsetX =
                    photoEditorState.offsetX;

                photoEditorState.dragStartOffsetY =
                    photoEditorState.offsetY;
            }else if(
                photoEditorState.dragPointers.size === 2
            ){
                photoEditorState.pinchStartDistance =
                    photoPointerDistance();

                photoEditorState.pinchStartZoom =
                    photoEditorState.zoom;
            }
        },
        {passive:false}
    );


    photoEditorCanvas.addEventListener(
        "pointermove",
        function(event){
            if(
                !photoEditorState.dragPointers.has(
                    event.pointerId
                )
            ){
                return;
            }

            event.preventDefault();

            photoEditorState.dragPointers.set(
                event.pointerId,
                {
                    x:event.clientX,
                    y:event.clientY
                }
            );

            if(
                photoEditorState.dragPointers.size === 1
            ){
                const rect =
                    photoEditorCanvas.getBoundingClientRect();

                const scaleX =
                    rect.width
                        ? photoEditorCanvas.width / rect.width
                        : 1;

                const scaleY =
                    rect.height
                        ? photoEditorCanvas.height / rect.height
                        : 1;

                const dx =
                    (event.clientX -
                     photoEditorState.dragStartX) *
                    scaleX;

                const dy =
                    (event.clientY -
                     photoEditorState.dragStartY) *
                    scaleY;

                photoEditorState.offsetX =
                    photoEditorState.dragStartOffsetX +
                    dx;

                photoEditorState.offsetY =
                    photoEditorState.dragStartOffsetY +
                    dy;

                photoEditorRender();
                return;
            }

            if(
                photoEditorState.dragPointers.size === 2 &&
                photoEditorState.pinchStartDistance > 0
            ){
                const currentDistance =
                    photoPointerDistance();

                const factor =
                    currentDistance /
                    photoEditorState.pinchStartDistance;

                photoEditorSetZoom(
                    photoEditorState.pinchStartZoom *
                    factor
                );
            }
        },
        {passive:false}
    );


    function clearPhotoPointer(event){
        photoEditorState.dragPointers.delete(
            event.pointerId
        );

        if(
            photoEditorState.dragPointers.size < 2
        ){
            photoEditorState.pinchStartDistance = 0;
        }

        try{
            photoEditorCanvas.releasePointerCapture(
                event.pointerId
            );
        }catch(e){}
    }


    photoEditorCanvas.addEventListener(
        "pointerup",
        clearPhotoPointer
    );

    photoEditorCanvas.addEventListener(
        "pointercancel",
        clearPhotoPointer
    );

    photoEditorCanvas.addEventListener(
        "pointerleave",
        function(event){
            if(event.pointerType === "mouse"){
                clearPhotoPointer(event);
            }
        }
    );


    photoEditorCanvas.addEventListener(
        "wheel",
        function(event){
            event.preventDefault();

            photoEditorSetZoom(
                photoEditorState.zoom +
                (event.deltaY > 0 ? -.06 : .06)
            );
        },
        {passive:false}
    );
}


/* =========================================================
   Final export: exactly one edited image generation.
   Then attach it to the existing file input and open the
   EXISTING confirmation modal.
   ========================================================= */

function photoCanvasToBlob(canvas,type,quality){
    return new Promise(function(resolve,reject){
        canvas.toBlob(
            function(blob){
                if(blob){
                    resolve(blob);
                }else{
                    reject(
                        new Error("Edited photo export नहीं हो सका।")
                    );
                }
            },
            type,
            quality
        );
    });
}


async function photoEditorExport(){
    if(!photoEditorState.sourceCanvas){
        throw new Error("Photo editor तैयार नहीं है।");
    }

    const exportCanvas =
        document.createElement("canvas");

    exportCanvas.width =
        PHOTO_EDITOR_EXPORT_DIM;

    exportCanvas.height =
        PHOTO_EDITOR_EXPORT_DIM;

    const ctx =
        exportCanvas.getContext("2d",{
            alpha:false
        });

    if(!ctx){
        throw new Error("Export canvas उपलब्ध नहीं है।");
    }

    ctx.fillStyle = "#ffffff";
    ctx.fillRect(
        0,
        0,
        PHOTO_EDITOR_EXPORT_DIM,
        PHOTO_EDITOR_EXPORT_DIM
    );

    /*
     * Render the original working canvas directly at export
     * resolution so the final file is not upscaled from the
     * small on-screen preview. Filter is applied exactly once.
     */
    photoEditorDrawToContext(
        ctx,
        PHOTO_EDITOR_EXPORT_DIM,
        false
    );
    let quality = .93;

    let blob =
        await photoCanvasToBlob(
            exportCanvas,
            "image/jpeg",
            quality
        );

    /*
     * Keep the final client-generated file under the same
     * 5 MB limit expected by the existing server validation.
     */
    while(
        blob.size > PHOTO_EDITOR_MAX_FILE_BYTES &&
        quality > .68
    ){
        quality -= .05;

        blob =
            await photoCanvasToBlob(
                exportCanvas,
                "image/jpeg",
                quality
            );
    }

    if(blob.size > PHOTO_EDITOR_MAX_FILE_BYTES){
        throw new Error(
            "Edited photo 5 MB से अधिक बन रही है। कृपया कम zoom के साथ फिर कोशिश करें।"
        );
    }

    const originalName =
        photoEditorState.activeFile?.name ||
        "student-photo";

    const newName =
        originalName.replace(
            /\.[^.]+$/,
            ""
        ) +
        "-edited.jpg";

    return new File(
        [blob],
        newName,
        {
            type:"image/jpeg",
            lastModified:Date.now()
        }
    );
}


function photoEditorAttachFile(file){
    if(!photoInput){
        throw new Error("Photo input उपलब्ध नहीं है।");
    }

    if(
        !window.DataTransfer
    ){
        throw new Error(
            "इस WebView में edited photo handoff supported नहीं है। कृपया app को अपडेट करें।"
        );
    }

    const transfer =
        new DataTransfer();

    transfer.items.add(file);

    photoInput.files =
        transfer.files;

    if(
        !photoInput.files ||
        !photoInput.files.length
    ){
        throw new Error(
            "Edited photo को upload form में attach नहीं किया जा सका।"
        );
    }
}


/* =========================================================
   Editor open / close
   ========================================================= */

async function openPhotoEditor(file){
    if(!file) return;

    if(
        file.size > PHOTO_EDITOR_MAX_FILE_BYTES
    ){
        showPhotoError(
            "Photo का आकार 5 MB से अधिक नहीं होना चाहिए।"
        );
        if(photoInput) photoInput.value = "";
        return;
    }

    const allowed = [
        "image/jpeg",
        "image/png",
        "image/webp"
    ];

    if(!allowed.includes(file.type)){
        showPhotoError(
            "केवल JPG, PNG या WEBP photo चुनें।"
        );
        if(photoInput) photoInput.value = "";
        return;
    }

    photoEditorState.activeFile = file;
    photoEditorState.opened = true;
    photoEditorState.zoom = 1;
    photoEditorState.rotation = 0;
    photoEditorState.offsetX = 0;
    photoEditorState.offsetY = 0;
    photoEditorState.filter = "normal";
    photoEditorState.dragPointers.clear();

    try{
        photoEditorState.sourceCanvas =
            await photoPrepareWorkingCanvas(file);

        if(
            !photoEditorState.sourceCanvas ||
            !photoEditorState.sourceCanvas.width
        ){
            throw new Error(
                "Photo को editor में load नहीं किया जा सका।"
            );
        }

        showModal(photoEditorModal);

        photoEditorState.opened = true;

        photoEditorSetZoom(1);
        photoEditorRender();
        photoEditorRenderFilterThumbs();

    }catch(error){
        photoEditorState.sourceCanvas = null;
        photoEditorState.activeFile = null;

        if(photoInput){
            photoInput.value = "";
        }

        showPhotoError(
            error.message ||
            "Photo editor में photo load नहीं हो सकी।"
        );
    }
}


function cancelPhotoEditor(){
    photoEditorState.opened = false;
    photoEditorState.sourceCanvas = null;
    photoEditorState.activeFile = null;
    photoEditorState.dragPointers.clear();

    hideModal(photoEditorModal);

    if(photoInput){
        photoInput.value = "";
    }
}


/* =========================================================
   File selected -> OPEN EDITOR, NOT UPLOAD
   ========================================================= */

if(photoInput){

    photoInput.addEventListener(
        "change",
        function(){
            if(
                !this.files ||
                !this.files.length
            ){
                return;
            }

            const file = this.files[0];

            openPhotoEditor(file);
        }
    );
}


/* =========================================================
   Existing change confirmation
   ========================================================= */

function openChangeConfirmation(){
    showModal(changeConfirmModal);
}


function closeChangeConfirmation(){
    hideModal(changeConfirmModal);

    if(photoInput){
        photoInput.value = "";
    }

    photoEditorState.activeFile = null;
}


function confirmChangePhoto(){
    if (window.pjmcPhotoActionBlocked && window.pjmcPhotoActionBlocked()) {
        return;
    }
    if(
        !photoInput ||
        !photoInput.files ||
        !photoInput.files.length
    ){
        closeChangeConfirmation();
        return;
    }

    /*
     * IMPORTANT:
     * This remains the existing normal multipart form submit.
     * No AJAX upload is used for the photo save.
     */
    photoChangeForm.submit();
}


/* =========================================================
   Apply editor -> attach edited file -> EXISTING confirmation
   ========================================================= */

async function applyPhotoEditor(){
    if(
        !photoEditorState.sourceCanvas ||
        !photoInput
    ){
        return;
    }

    if(photoEditorApplyBtn){
        photoEditorApplyBtn.disabled = true;
    }

    if(photoEditorBusy){
        photoEditorBusy.classList.add("show");
        photoEditorBusy.setAttribute(
            "aria-hidden",
            "false"
        );
    }

    try{
        const editedFile =
            await photoEditorExport();

        photoEditorAttachFile(editedFile);

        hideModal(photoEditorModal);

        setTimeout(function(){
            showModal(changeConfirmModal);
        },180);

    }catch(error){
        showPhotoError(
            error.message ||
            "Edited photo save के लिए तैयार नहीं हो सकी।"
        );

    }finally{

        if(photoEditorBusy){
            photoEditorBusy.classList.remove("show");
            photoEditorBusy.setAttribute(
                "aria-hidden",
                "true"
            );
        }

        if(photoEditorApplyBtn){
            photoEditorApplyBtn.disabled = false;
        }
    }
}


/* =========================================================
   Existing Remove Confirmation
   ========================================================= */

function openRemoveConfirmation(){
    if (window.pjmcPhotoActionBlocked && window.pjmcPhotoActionBlocked()) {
        return;
    }
    closePhotoModal();

    setTimeout(function(){
        showModal(removeConfirmModal);
    },180);
}


function closeRemoveConfirmation(){
    hideModal(removeConfirmModal);
}


function confirmRemovePhoto(){
    if (window.pjmcPhotoActionBlocked && window.pjmcPhotoActionBlocked()) {
        return;
    }
    photoRemoveForm.submit();
}


/* =========================================================
   Click outside
   ========================================================= */

if(photoModal){
    photoModal.addEventListener(
        "click",
        function(event){
            if(event.target === photoModal){
                closePhotoModal();
            }
        }
    );
}


if(photoEditorModal){
    photoEditorModal.addEventListener(
        "click",
        function(event){
            if(event.target === photoEditorModal){
                cancelPhotoEditor();
            }
        }
    );
}


if(changeConfirmModal){
    changeConfirmModal.addEventListener(
        "click",
        function(event){
            if(event.target === changeConfirmModal){
                closeChangeConfirmation();
            }
        }
    );
}


if(removeConfirmModal){
    removeConfirmModal.addEventListener(
        "click",
        function(event){
            if(event.target === removeConfirmModal){
                closeRemoveConfirmation();
            }
        }
    );
}


/* =========================================================
   ESC
   ========================================================= */

document.addEventListener(
    "keydown",
    function(event){

        if(event.key !== "Escape"){
            return;
        }

        if(
            profilePhotoFullscreen &&
            profilePhotoFullscreen.classList.contains("show")
        ){
            closeProfilePhotoFullscreen();
        }
        else if(
            photoEditorModal &&
            photoEditorModal.classList.contains("show")
        ){
            cancelPhotoEditor();
        }
        else if(
            photoModal &&
            photoModal.classList.contains("show")
        ){
            closePhotoModal();
        }
        else if(
            changeConfirmModal &&
            changeConfirmModal.classList.contains("show")
        ){
            closeChangeConfirmation();
        }
        else if(
            removeConfirmModal &&
            removeConfirmModal.classList.contains("show")
        ){
            closeRemoveConfirmation();
        }

    }
);
</script>


<script>
/* =========================================================
   PJMC LANGUAGE SYSTEM
   हिन्दी + मैथिली + English
========================================================= */

const LANG = {

    hi:{
         student_art:"छात्र कला",
         student_art_subtitle:"रचनात्मक कोना",
        language_name:"हिन्दी",
        welcome_back:"वापसी पर स्वागत है,",
        my_profile:"मेरी प्रोफाइल",
        view_profile:"प्रोफाइल देखें",
        notifications:"सूचनाएँ",
        notification_unread:"अपठित",
        notification_up_to_date:"सभी सूचनाएँ पढ़ी गईं",
        notification_count_unavailable:"गिनती उपलब्ध नहीं",
        notification_live_unconfirmed:"लाइव अपडेट की पुष्टि नहीं",
        notification_unread_widget:"अपठित सूचनाएँ",
        fees:"फीस",
        paid:"जमा है",
        pending:"बाकी है",
        results:"परिणाम",
        academic:"शैक्षणिक",
        documents:"दस्तावेज़",
        certificates:"प्रमाण-पत्र",
        gallery:"गैलरी",
        photos_videos:"फोटो और वीडियो",
        study_material:"अध्ययन सामग्री",
        notes_pdf:"नोट्स और PDF",
        homework:"गृहकार्य",
        daily_assignment:"दैनिक काज",
        ai_teacher:"AI शिक्षक",
        help_24:"24×7 सहायता",
        notice:"सूचना",
        latest:"नवीनतम",
        quick_status:"📊 त्वरित स्थिति",
        student_status:"विद्यार्थी की स्थिति",
        fee_status:"फीस की स्थिति",
        current_class:"वर्तमान कक्षा",
        roll_number:"रोल नंबर",
        student_information:"👨‍🎓 विद्यार्थी की जानकारी",
        show_student_info:"दिखाएँ",
        hide_student_info:"छिपाएँ",
        admission_no:"नामांकन संख्या",
        father_name:"पिता का नाम",
        mobile:"मोबाइल नंबर",
        status:"स्थिति",
        latest_notice:"📢 नवीनतम सूचना",
        upcoming_events:"📅 आगामी कार्यक्रम",
        half_yearly:"अर्धवार्षिक परीक्षा",
        upcoming:"आगामी",
        achievements:"उपलब्धियाँ",
        explore_universe:"दुनिया देखें",
        universe_subtitle:"ग्रहों की दुनिया",
        chat:"चैट",
        quote_day:"🌟 आज का विचार",
        birthday_corner:"🎂 जन्मदिन कोना",
        home:"होम",
        study:"पढ़ाई",
        memory:"यादें",
        profile:"प्रोफाइल",
        welcome_notice:"🎉 ❤️ पवन झा मैथमेटिक्स क्लासेज में आपका स्वागत है ❤️",
        all_notices:"सभी सूचनाएँ यहाँ दिखाई देंगी।",
        birthday_text:"पवन झा मैथमेटिक्स क्लासेज की ओर से जन्मदिन की शुभकामनाएँ।",
        greeting_morning:"🌞 सुप्रभात",
        greeting_afternoon:"☀️ नमस्कार",
        greeting_evening:"🌙 शुभ संध्या"
    },

    mai:{
         student_art:"विद्यार्थीक कला",
         student_art_subtitle:"रचनात्मक कोना",
        language_name:"मैथिली",
        welcome_back:"फेर सँ स्वागत अछि,",
        my_profile:"हमर प्रोफाइल 😎",
        view_profile:"प्रोफाइल देखू",
        notifications:"की नबका खबर छै? 👀",
        notification_unread:"बिनु पढ़ल",
        notification_up_to_date:"सभ सूचना पढ़ल गेल",
        notification_count_unavailable:"गिनती उपलब्ध नहि",
        notification_live_unconfirmed:"लाइव अपडेटक पुष्टि नहि",
        notification_unread_widget:"बिनु पढ़ल सूचना",
        fees:"फीस जमा केलहुँ कि नहि? 😂",
        paid:"जमा अछि",
        pending:"बाकी अछि",
        results:"अपन नंबरक हाल देखू 📊",
        academic:"पढ़ाइ",
        documents:"जरुरी कागज-पत्तर सभ 📂",
        certificates:"प्रमाण-पत्र",
        gallery:"यादक पिटारा 📸",
        photos_videos:"फोटो आ वीडियो",
        study_material:"पढ़ाइक खजाना 📚",
        notes_pdf:"नोट्स आ PDF",
        homework:"गृहकार्य कऽ लेलहुँ कि एखनहुँ बाकी छै? 😄",
        daily_assignment:"दैनिक काज",
        ai_teacher:"हमर AI गुरुजी 🤖",
        help_24:"24×7 मदद",
        notice:"सुनू-सुनू एमहर सुनू! 📢",
        latest:"नवका खबर",
        quick_status:"झटपट हालचाल 😄",
        student_status:"विद्यार्थीक स्थिति",
        fee_status:"फीसक स्थिति",
        current_class:"अहाँक कक्षा",
        roll_number:"रोल नंबर",
        student_information:"अहाँक पूरा परिचय",
        show_student_info:"देखाउ",
        hide_student_info:"नुकाउ",
        admission_no:"नामांकन संख्या",
        father_name:"पिताक नाम",
        mobile:"मोबाइल नंबर",
        status:"स्थिति",
        latest_notice:"नवका खबर",
        upcoming_events:"आगाँ की होमय वाला छै 📅",
        half_yearly:"अर्धवार्षिक परीक्षा",
        upcoming:"आगाँ अछि",
        achievements:"अहाँक उपलब्धि",
        explore_universe:"ब्रह्माण्डक सैर करू",
        universe_subtitle:"ग्रह सभक दुनिया",
        chat:"कनी बात करू",
        quote_day:"🌟 आइक विचार",
        birthday_corner:"🎂 जन्मदिन कोना",
        home:"घर",
        study:"पढ़ाइ",
        memory:"याद",
        profile:"प्रोफाइल",
        welcome_notice:"🎉 ❤️पवन झा मैथमेटिक्स क्लासेजमे अहाँक हार्दिक स्वागत अछि❤️",
        all_notices:"सभटा नव सूचना एतय देखाओल जाएत।",
        birthday_text:"पवन झा मैथमेटिक्स क्लासेज दिस सँ जन्मदिनक हार्दिक शुभकामना।",
        greeting_morning:"🌞 सुप्रभात",
        greeting_afternoon:"☀️ प्रणाम",
        greeting_evening:"🌙 शुभ संध्या"
    },

    en:{
         student_art:"Student Art",
         student_art_subtitle:"Creative Corner",
        language_name:"English",
        welcome_back:"Welcome Back,",
        my_profile:"My Profile",
        view_profile:"View Profile",
        notifications:"Notifications",
        notification_unread:"Unread",
        notification_up_to_date:"Up to date",
        notification_count_unavailable:"Count unavailable",
        notification_live_unconfirmed:"Live sync not confirmed",
        notification_unread_widget:"Unread Notifications",
        fees:"Fees",
        paid:"Paid",
        pending:"Pending",
        results:"Results",
        academic:"Academic",
        documents:"Documents",
        certificates:"Certificates",
        gallery:"Album",
        photos_videos:"Photos & Videos",
        study_material:"Study Material",
        notes_pdf:"Notes & PDF",
        homework:"Homework",
        daily_assignment:"Daily Assignment",
        ai_teacher:"AI Teacher",
        help_24:"24×7 Help",
        notice:"Important Notice",
        latest:"Latest",
        quick_status:"📊 Quick Status",
        student_status:"Student Status",
        fee_status:"Fee Status",
        current_class:"Current Class",
        roll_number:"Roll Number",
        student_information:"👨‍🎓 Student Information",
        show_student_info:"Show",
        hide_student_info:"Hide",
        admission_no:"Admission No.",
        father_name:"Father Name",
        mobile:"Mobile",
        status:"Status",
        latest_notice:"📢 Latest Notice",
        upcoming_events:"📅 Upcoming Events",
        half_yearly:"Half Yearly Examination",
        upcoming:"Upcoming",
        achievements:"Achievements",
        explore_universe:"Explore Universe",
        universe_subtitle:"Discover the planets",
        chat:"Chat",
        quote_day:"🌟 Quote of the Day",
        birthday_corner:"🎂 Birthday Corner",
        home:"Home",
        study:"Study",
        memory:"Memory",
        profile:"Profile",
        welcome_notice:"🎉 ❤️Welcome to Pawan Jha Mathematics Classes❤️",
        all_notices:"All notices will appear here.",
        birthday_text:"Birthday wishes from Pawan Jha Mathematics Classes.",
        greeting_morning:"🌞 Good Morning",
        greeting_afternoon:"☀️ Good Afternoon",
        greeting_evening:"🌙 Good Evening"
    }

};


function toggleLanguageMenu(){

    document
        .getElementById("languageMenu")
        .classList
        .toggle("show");

}


function setLanguage(lang){

    const dict=LANG[lang];

    if(!dict) return;

    document
        .querySelectorAll("[data-i18n]")
        .forEach(function(el){

            const key=el.getAttribute("data-i18n");

            if(dict[key]){
                el.textContent=dict[key];
            }

        });


    document.getElementById("currentLanguage").textContent=
        dict.language_name;


    document
        .querySelectorAll(".language-option")
        .forEach(function(btn){

            btn.classList.toggle(
                "active",
                btn.dataset.lang===lang
            );

        });


    localStorage.setItem(
        "pjmc_language",
        lang
    );


    window.dispatchEvent(new CustomEvent('pjmc-notice-language', {detail:lang}));
    updateGreeting(lang);


    document
        .getElementById("languageMenu")
        .classList
        .remove("show");

}


function updateGreeting(lang){

    const title=
        document.querySelector(".greeting-title");

    if(!title) return;

    const hour=new Date().getHours();

    if(hour<12){
        title.textContent=LANG[lang].greeting_morning;
    }
    else if(hour<17){
        title.textContent=LANG[lang].greeting_afternoon;
    }
    else{
        title.textContent=LANG[lang].greeting_evening;
    }

}


document.addEventListener(
    "click",
    function(event){

        const box=
            document.querySelector(".language-switcher");

        if(
            box &&
            !box.contains(event.target)
        ){

            document
                .getElementById("languageMenu")
                .classList
                .remove("show");

        }

    }
);


document.addEventListener(
    "DOMContentLoaded",
    function(){

        const saved=
            localStorage.getItem("pjmc_language")
            || "hi";

        setLanguage(saved);

    }
);

</script>


<script>
window.addEventListener("load",function(){
    const suvicharElement=document.getElementById("suvicharModal");
    const offerElement=document.getElementById("offerModal");
    const suvicharModal=suvicharElement ? new bootstrap.Modal(suvicharElement) : null;
    const offerModal=offerElement ? new bootstrap.Modal(offerElement) : null;
    const offerStorageKey="offer_closed_time_v3_<?php echo $student['id']; ?>";
    const suvicharAutoShow=<?php echo $suvicharAutoShow ? 'true' : 'false'; ?>;
    const suvicharSeenThisLogin=<?php echo !empty($_SESSION['suvichar_seen_this_login']) ? 'true' : 'false'; ?>;
    const offerClosedThisLogin=<?php echo !empty($_SESSION['offer_closed_this_login']) ? 'true' : 'false'; ?>;
    const fourHours=4*60*60*1000;
    let offerTimer=null;

    function showOffer(){
        if(!offerModal || !offerElement)return;
        setTimeout(function(){offerModal.show();},150);
    }

    function scheduleOfferAfterFourHours(){
        if(!offerModal || !offerElement)return;
        if(offerTimer)clearTimeout(offerTimer);

        const lastTime=parseInt(localStorage.getItem(offerStorageKey)||"0",10);
        if(!lastTime){
            showOffer();
            return;
        }

        const elapsed=Date.now()-lastTime;
        const remaining=Math.max(0,fourHours-elapsed);

        offerTimer=setTimeout(function(){
            showOffer();
        },remaining+100);
    }

    async function markOfferClosed(){
        try{
            const body=new URLSearchParams();
            body.set("action","mark_offer_closed");
            body.set("suvichar_csrf","<?php echo htmlspecialchars($suvicharCsrf,ENT_QUOTES); ?>");
            await fetch(window.location.href,{
                method:"POST",
                headers:{
                    "Content-Type":"application/x-www-form-urlencoded; charset=UTF-8",
                    "X-Requested-With":"XMLHttpRequest"
                },
                body:body.toString()
            });
        }catch(e){}
    }

    async function markSuvicharSeen(){
        try{
            const body=new URLSearchParams();
            body.set("action","mark_suvichar_seen");
            body.set("suvichar_csrf","<?php echo htmlspecialchars($suvicharCsrf,ENT_QUOTES); ?>");
            await fetch(window.location.href,{
                method:"POST",
                headers:{
                    "Content-Type":"application/x-www-form-urlencoded; charset=UTF-8",
                    "X-Requested-With":"XMLHttpRequest"
                },
                body:body.toString()
            });
        }catch(e){}
    }

    if(offerElement){
        offerElement.addEventListener("hidden.bs.modal",function(){
            localStorage.setItem(offerStorageKey,Date.now());
            markOfferClosed();
            scheduleOfferAfterFourHours();
        });
    }

    if(suvicharElement){
        suvicharElement.addEventListener("hidden.bs.modal",function(){
            markSuvicharSeen();
            setTimeout(function(){
                /* New login: Offer is shown again regardless of old localStorage.
                   Same login: keep the 4-hour cycle after the last close. */
                if(!offerClosedThisLogin){
                    showOffer();
                }else{
                    scheduleOfferAfterFourHours();
                }
            },5000);
        });
    }

    /* New login => Offer appears again. Same login => next Offer after 4 hours. */
    if(suvicharModal && suvicharAutoShow){
        setTimeout(function(){suvicharModal.show();},500);
    }else if(!offerClosedThisLogin){
        showOffer();
    }else{
        scheduleOfferAfterFourHours();
    }

    const openFormBtn=document.getElementById("openSuvicharForm");
    const cancelFormBtn=document.getElementById("cancelSuvicharBtn");
    const formBox=document.getElementById("suvicharFormBox");
    const textBox=document.getElementById("suvicharText");
    const submitBtn=document.getElementById("submitSuvicharBtn");
    const messageBox=document.getElementById("suvicharFormMessage");

    /* =========================================================
       DASHBOARD SUVICHAR FORM
       Uses the same existing submit_student_suvichar handler
       and the same existing suvichar_csrf token as the popup.
       ========================================================= */
    const dashboardOpenBtn=document.getElementById("dashboardOpenSuvicharBtn");
    const dashboardModal=document.getElementById("dashboardSuvicharModal");
    const dashboardCloseBtn=document.getElementById("dashboardCloseSuvicharBtn");
    const dashboardTextBox=document.getElementById("dashboardSuvicharText");
    const dashboardSubmitBtn=document.getElementById("dashboardSubmitSuvicharBtn");
    const dashboardMessageBox=document.getElementById("dashboardSuvicharMessage");
    const dashboardCounter=document.getElementById("dashboardSuvicharCounter");

    const openDashboardSuvicharModal=function(){
        if(!dashboardModal) return;
        dashboardModal.classList.add("show");
        dashboardModal.setAttribute("aria-hidden","false");
        if(dashboardOpenBtn) dashboardOpenBtn.setAttribute("aria-expanded","true");
        setTimeout(function(){
            if(dashboardTextBox) dashboardTextBox.focus();
        },80);
    };

    const closeDashboardSuvicharModal=function(){
        if(!dashboardModal) return;
        dashboardModal.classList.remove("show");
        dashboardModal.setAttribute("aria-hidden","true");
        if(dashboardOpenBtn) dashboardOpenBtn.setAttribute("aria-expanded","false");
    };

    if(dashboardOpenBtn){
        dashboardOpenBtn.addEventListener("click",openDashboardSuvicharModal);
    }
    if(dashboardCloseBtn){
        dashboardCloseBtn.addEventListener("click",closeDashboardSuvicharModal);
    }
    if(dashboardModal){
        dashboardModal.addEventListener("click",function(event){
            if(event.target===dashboardModal) closeDashboardSuvicharModal();
        });
    }

    if(dashboardTextBox && dashboardCounter){
        const updateDashboardSuvicharCounter=function(){
            dashboardCounter.textContent=(dashboardTextBox.value || "").length+"/1000";
        };
        dashboardTextBox.addEventListener("input",updateDashboardSuvicharCounter);
        updateDashboardSuvicharCounter();
    }

    if(dashboardSubmitBtn && dashboardTextBox){
        dashboardSubmitBtn.addEventListener("click",async function(){
            const text=(dashboardTextBox.value || "").trim();

            if(!text){
                if(dashboardMessageBox){
                    dashboardMessageBox.className="dashboard-suvichar-message error";
                    dashboardMessageBox.textContent="कृपया अपना सुविचार लिखें।";
                }
                dashboardTextBox.focus();
                return;
            }

            if(text.length>1000){
                if(dashboardMessageBox){
                    dashboardMessageBox.className="dashboard-suvichar-message error";
                    dashboardMessageBox.textContent="सुविचार 1000 अक्षरों से अधिक नहीं होना चाहिए।";
                }
                return;
            }

            dashboardSubmitBtn.disabled=true;
            dashboardSubmitBtn.textContent="भेजा जा रहा है...";

            if(dashboardMessageBox){
                dashboardMessageBox.className="dashboard-suvichar-message";
                dashboardMessageBox.textContent="";
            }

            try{
                const body=new URLSearchParams();
                body.set("action","submit_student_suvichar");
                body.set("suvichar_csrf","<?php echo htmlspecialchars($suvicharCsrf,ENT_QUOTES); ?>");
                body.set("suvichar_text",text);

                const response=await fetch(window.location.href,{
                    method:"POST",
                    headers:{
                        "Content-Type":"application/x-www-form-urlencoded; charset=UTF-8",
                        "X-Requested-With":"XMLHttpRequest"
                    },
                    body:body.toString()
                });

                const data=await response.json();

                if(!data.success){
                    throw new Error(data.message || "सुविचार भेजा नहीं जा सका।");
                }

                dashboardTextBox.value="";

                if(dashboardCounter){
                    dashboardCounter.textContent="0/1000";
                }

                if(dashboardMessageBox){
                    dashboardMessageBox.className="dashboard-suvichar-message success";
                    dashboardMessageBox.textContent=data.message || "आपका सुविचार Admin Approval के लिए भेज दिया गया है।";
                }

                /* Keep success feedback visible briefly, then close the modal. */
                setTimeout(function(){
                    closeDashboardSuvicharModal();
                    if(dashboardMessageBox){
                        dashboardMessageBox.className="dashboard-suvichar-message";
                        dashboardMessageBox.textContent="";
                    }
                },1400);

            }catch(error){
                if(dashboardMessageBox){
                    dashboardMessageBox.className="dashboard-suvichar-message error";
                    dashboardMessageBox.textContent=error.message || "सुविचार भेजा नहीं जा सका।";
                }
            }finally{
                dashboardSubmitBtn.disabled=false;
                dashboardSubmitBtn.textContent="भेजें ✨";
            }
        });
    }

    document.addEventListener("keydown",function(event){
        if(event.key==="Escape" && dashboardModal && dashboardModal.classList.contains("show")){
            closeDashboardSuvicharModal();
        }
    });

    if(openFormBtn && formBox)openFormBtn.addEventListener("click",function(){formBox.classList.add("show");openFormBtn.style.display="none";setTimeout(function(){if(textBox)textBox.focus();},50);});
    if(cancelFormBtn && formBox)cancelFormBtn.addEventListener("click",function(){formBox.classList.remove("show");if(openFormBtn)openFormBtn.style.display="";if(messageBox)messageBox.textContent="";});

    if(submitBtn){
        submitBtn.addEventListener("click",async function(){
            const text=(textBox?textBox.value:"").trim();
            if(!text){if(messageBox)messageBox.textContent="कृपया अपना सुविचार लिखें।";return;}
            submitBtn.disabled=true;submitBtn.textContent="भेजा जा रहा है...";if(messageBox)messageBox.textContent="";
            try{
                const body=new URLSearchParams();
                body.set("action","submit_student_suvichar");
                body.set("suvichar_csrf","<?php echo htmlspecialchars($suvicharCsrf,ENT_QUOTES); ?>");
                body.set("suvichar_text",text);
                const response=await fetch(window.location.href,{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded; charset=UTF-8","X-Requested-With":"XMLHttpRequest"},body:body.toString()});
                const data=await response.json();
                if(!data.success)throw new Error(data.message||"सुविचार भेजा नहीं जा सका।");
                if(textBox)textBox.value="";if(formBox)formBox.classList.remove("show");if(openFormBtn)openFormBtn.style.display="";if(messageBox)messageBox.textContent=data.message;
                setTimeout(function(){if(suvicharModal)suvicharModal.hide();},1000);
            }catch(error){if(messageBox)messageBox.textContent=error.message||"सुविचार भेजा नहीं जा सका।";}
            finally{submitBtn.disabled=false;submitBtn.textContent="भेजें ✨";}
        });
    }
});
</script>



<script>
/* =========================================================
   PJMC LIVE ACCOUNT + PHOTO RESTRICTIONS — STEP 5
   Login is not disabled. Live checks reuse the dashboard URL.
   ========================================================= */
(function(){
    'use strict';

    let restrictionState = <?php echo json_encode(
        $pjmcStudentRestrictions,
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE |
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    ); ?>;
    const studentName = <?php echo json_encode(
        trim((string)($student['student_name'] ?? 'Student')),
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE |
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    ); ?>;
    const studentId = <?php echo (int)$student_id; ?>;
    const lockOverlay = document.getElementById('pjmc-account-lock');
    const photoOverlay = document.getElementById('pjmc-photo-warning');
    const whatsappAccount = document.getElementById('pjmcAccountBlockWhatsapp');
    const whatsappPhoto = document.getElementById('pjmcPhotoBlockWhatsapp');

    let serverOffset = Number(restrictionState.server_now_unix || 0) * 1000 - Date.now();
    let restrictionCheckBusy = false;
    let lastExpiryCheck = 0;

    function getRestriction(type) {
        return restrictionState[type] || {blocked:false};
    }

    function pjmcIndiaDate(unixSeconds) {
        if (!unixSeconds) return 'जब तक Admin Unblock न करें';
        return new Intl.DateTimeFormat('hi-IN', {
            timeZone:'Asia/Kolkata',dateStyle:'medium',timeStyle:'short'
        }).format(new Date(Number(unixSeconds) * 1000));
    }

    function pjmcRemain(unixSeconds) {
        if (!unixSeconds) return 'Admin के Unblock करने तक';
        const seconds = Math.max(0, Math.ceil((Number(unixSeconds) * 1000 - (Date.now() + serverOffset)) / 1000));
        const days = Math.floor(seconds / 86400);
        const hours = Math.floor((seconds % 86400) / 3600);
        const minutes = Math.floor((seconds % 3600) / 60);
        const secs = seconds % 60;
        const pad = value => String(value).padStart(2,'0');
        return (days ? days + 'd ' : '') + pad(hours) + ':' + pad(minutes) + ':' + pad(secs);
    }

    function pjmcRenderRestrictionTimer() {
        for (const item of [
            ['account','pjmcAccountBlockCountdown','pjmcAccountBlockUntil'],
            ['photo','pjmcPhotoBlockCountdown','pjmcPhotoBlockUntil']
        ]) {
            const restriction = getRestriction(item[0]);
            if (!restriction.blocked) continue;
            document.getElementById(item[1]).textContent = pjmcRemain(restriction.blocked_until_unix);
            document.getElementById(item[2]).textContent =
                restriction.blocked_until_unix
                  ? 'Valid till: ' + pjmcIndiaDate(restriction.blocked_until_unix)
                  : 'Admin द्वारा मैन्युअल Unblock होने तक';
        }
    }

    function pjmcBuildWhatsappLink(type) {
        const issue = type === 'photo'
            ? 'मेरी Photo Change और Remove सुविधा पर प्रतिबंध है।'
            : 'मेरे Student Dashboard Account पर प्रतिबंध है।';
        const msg = 'नमस्ते PJMC Admin, मैं ' + studentName + ' (Student ID: ' + studentId + ') हूँ। '
            + issue + ' कृपया जाँच करके सहायता करें।';
        return 'https://wa.me/919117921793?text=' + encodeURIComponent(msg);
    }

    function pjmcHidePhotoWarning() {
        photoOverlay.classList.remove('show');
        photoOverlay.setAttribute('aria-hidden','true');
    }

    function pjmcApplyRestrictions(nextState) {
        const previousBlocked = lockOverlay.classList.contains('show');
        restrictionState = nextState;
        serverOffset = Number(nextState.server_now_unix || 0) * 1000 - Date.now();

        const account = getRestriction('account');
        const photo = getRestriction('photo');
        document.getElementById('pjmcAccountBlockReason').textContent = account.reason || 'Admin द्वारा लगाया गया प्रतिबंध';
        document.getElementById('pjmcPhotoBlockReason').textContent = photo.reason || 'Admin द्वारा लगाया गया प्रतिबंध';
        whatsappAccount.href = pjmcBuildWhatsappLink('account');
        whatsappPhoto.href = pjmcBuildWhatsappLink('photo');

        const accountLocked = Boolean(account.blocked);
        lockOverlay.classList.toggle('show', accountLocked);
        lockOverlay.setAttribute('aria-hidden', accountLocked ? 'false':'true');
        document.body.classList.toggle('pjmc-account-locked', accountLocked);

        if (accountLocked) {
            pjmcHidePhotoWarning();
            if (!previousBlocked) whatsappAccount.focus({preventScroll:true});
        }
        if (!photo.blocked) pjmcHidePhotoWarning();
        pjmcRenderRestrictionTimer();
    }

    function pjmcShowPhotoWarning() {
        if (getRestriction('account').blocked) return true;
        if (!getRestriction('photo').blocked) return false;
        photoOverlay.classList.add('show');
        photoOverlay.setAttribute('aria-hidden','false');
        document.getElementById('pjmcPhotoWarnOk').focus({preventScroll:true});
        return true;
    }

    // Called from existing Change, Remove and Confirm photo buttons.
    window.pjmcPhotoActionBlocked = pjmcShowPhotoWarning;

    window.pjmcRefreshRestrictions = async function() {
        if (restrictionCheckBusy) return;
        restrictionCheckBusy = true;
        try {
            const response = await fetch(window.location.pathname + '?pjmc_restrictions_status=1', {
                method:'GET',credentials:'same-origin',cache:'no-store',
                headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}
            });
            if (response.status === 401) return;
            if (!response.ok) throw new Error('Restriction status unavailable');
            const result = await response.json();
            if (!result.success || !result.restrictions) throw new Error('Invalid restriction status');
            pjmcApplyRestrictions(result.restrictions);
        } catch (error) {
            // A temporary network outage must not silently remove an active block.
            console.warn('PJMC restriction check will retry on the next heartbeat.');
        } finally {
            restrictionCheckBusy = false;
        }
    };

    document.getElementById('pjmcPhotoWarnClose').addEventListener('click',pjmcHidePhotoWarning);
    document.getElementById('pjmcPhotoWarnOk').addEventListener('click',pjmcHidePhotoWarning);
    photoOverlay.addEventListener('click',event => {
        if (event.target === photoOverlay) pjmcHidePhotoWarning();
    });

    document.addEventListener('keydown',function(event) {
        if (getRestriction('account').blocked) {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopImmediatePropagation();
            }
            if (event.key === 'Tab') {
                const actions = [whatsappAccount,lockOverlay.querySelector('.pjmc-sec-logout')];
                const current = actions.indexOf(document.activeElement);
                const next = event.shiftKey ? (current === 0 ? actions.length-1 : 0)
                    : (current === actions.length-1 ? 0 : 1);
                actions[next].focus();
                event.preventDefault();
            }
        } else if (event.key === 'Escape' && photoOverlay.classList.contains('show')) {
            pjmcHidePhotoWarning();
            event.stopImmediatePropagation();
        }
    },true);

    document.addEventListener('visibilitychange',function() {
        if (!document.hidden) window.pjmcRefreshRestrictions();
    });
    window.addEventListener('focus',function() {window.pjmcRefreshRestrictions();});

    setInterval(function() {
        pjmcRenderRestrictionTimer();
        const now = Date.now() + serverOffset;
        const expiries = [getRestriction('account'),getRestriction('photo')];
        if (expiries.some(item => item.blocked && item.blocked_until_unix && Number(item.blocked_until_unix) * 1000 <= now)
            && Date.now() - lastExpiryCheck > 30000) {
            lastExpiryCheck = Date.now();
            window.pjmcRefreshRestrictions();
        }
    },1000);

    // Initial PHP-fetched status displays the correct popup immediately.
    pjmcApplyRestrictions(restrictionState);
})();
</script>

<script>
/* =========================================================
   LOGIN SESSION HEARTBEAT
   Updates login_sessions.last_active
========================================================= */
(function(){

    let heartbeatBusy=false;

    async function heartbeat(){

        if(heartbeatBusy) return;

        heartbeatBusy=true;

        try{

            const r=await fetch("heartbeat.php",{
                method:"POST",
                credentials:"same-origin",
                cache:"no-store",
                headers:{
                    "X-Requested-With":"XMLHttpRequest",
                    "Content-Type":"application/x-www-form-urlencoded; charset=UTF-8"
                },
                body:"heartbeat=1"
            });

            if(r.status===401){
                location.href="login.php";
                return;
            }

            const d=await r.json();

            if(!d || d.status!=="online"){
                location.href="login.php";
                return;
            }

            // Step 5: check live Account/Photo block status after heartbeat.
            // Existing heartbeat.php response/session behavior is unchanged.
            if (window.pjmcRefreshRestrictions) {
                await window.pjmcRefreshRestrictions();
            }

        }catch(e){

            /* Network failure पर student को तुरंत logout नहीं करें। */

        }finally{

            heartbeatBusy=false;

        }
    }

   heartbeat();

/* Every 60 seconds */
setInterval(heartbeat,60000);

    /*
     * IMPORTANT:
     * beforeunload/sendBeacon से logout नहीं किया जाता।
     * इससे Dashboard → Study/Profile जैसी normal navigation पर
     * student गलती से logout हो सकता है।
     * 5-minute auto-timeout server-side login_sessions से handle होगा।
     */

})();
</script>


<script src="/student/global-language.js"></script>
<script>
(function(){
    const root=document.getElementById('upcomingEventsCarousel');
    if(!root) return;

    const slides=Array.from(root.querySelectorAll('.upcoming-event-slide'));
    if(slides.length<=1) return;

    const dots=Array.from(root.querySelectorAll('.upcoming-events-dot'));
    const counter=root.querySelector('#upcomingEventsCounter');
    let current=0;
    let timer=null;
    let touchStartX=0;
    let touchStartY=0;
    let isTouching=false;

    function slideDuration(index){
        const value=parseInt(slides[index]?.dataset.slideSeconds || '5',10);
        return Math.max(3000,Math.min(30000,isNaN(value)?5000:value*1000));
    }

    function render(index){
        current=(index+slides.length)%slides.length;
        slides.forEach((slide,i)=>slide.classList.toggle('active',i===current));
        dots.forEach((dot,i)=>dot.classList.toggle('active',i===current));
        if(counter) counter.textContent=(current+1)+' / '+slides.length;
    }

    function restart(){
        clearTimeout(timer);
        timer=setTimeout(function(){
            render(current+1);
            restart();
        },slideDuration(current));
    }

    dots.forEach(dot=>{
        dot.addEventListener('click',function(){
            render(parseInt(this.dataset.slideIndex || '0',10));
            restart();
        });
    });

    root.addEventListener('touchstart',function(e){
        const touch=e.changedTouches[0];
        touchStartX=touch.clientX;
        touchStartY=touch.clientY;
        isTouching=true;
        clearTimeout(timer);
    },{passive:true});

    root.addEventListener('touchend',function(e){
        if(!isTouching) return;
        isTouching=false;
        const touch=e.changedTouches[0];
        const dx=touch.clientX-touchStartX;
        const dy=touch.clientY-touchStartY;
        if(Math.abs(dx)>45 && Math.abs(dx)>Math.abs(dy)){
            render(current+(dx<0?1:-1));
        }
        restart();
    },{passive:true});

    root.addEventListener('mouseenter',()=>clearTimeout(timer));
    root.addEventListener('mouseleave',restart);

    render(0);
    restart();
})();
</script>


<!-- =========================================================
     PJMC LIVE STUDENT MESSAGES - FIXED FLOATING BUBBLE
     This is a fixed overlay, NOT a footer element.
     It stays visible while the Dashboard is scrolled.
     ========================================================= -->

<?php
$pjmcDashboardMsgStudentIds = [];
try {
    $pjmcDashboardMsgStmt = $conn->prepare("
        SELECT id
        FROM students
        WHERE id <> ?
        ORDER BY id ASC
    ");
    $pjmcDashboardMsgStmt->execute([(int)$student_id]);
    $pjmcDashboardMsgStudentIds = array_map(
        'strval',
        $pjmcDashboardMsgStmt->fetchAll(PDO::FETCH_COLUMN)
    );
} catch (Throwable $pjmcDashboardMsgError) {
    error_log(
        "PJMC Dashboard Live Msg student list: " .
        $pjmcDashboardMsgError->getMessage()
    );
}
?>

<style id="pjmcDashboardLiveMsgStyle">
/* Fixed floating chat button: display only the uploaded PNG */
#pjmcDashboardLiveMsgBubble{
    position:fixed;
    right:18px;
    bottom:calc(92px + env(safe-area-inset-bottom));
    width:70px;
    height:70px;
    display:flex;
    align-items:center;
    justify-content:center;
    border:0;
    border-radius:50%;
    padding:0;
    background:transparent !important;
    color:inherit;
    text-decoration:none;
    box-shadow:none !important;
    z-index:100001;
    -webkit-tap-highlight-color:transparent;
    user-select:none;
    overflow:visible;
    transition:transform .16s ease;
}
#pjmcDashboardLiveMsgBubble:hover{
    color:inherit;
    background:transparent !important;
    box-shadow:none !important;
    transform:translateY(-2px) scale(1.03);
}
#pjmcDashboardLiveMsgBubble:active{
    transform:scale(.93);
}
/* Fallback: do not show the old emoji/icon, only the PNG */
#pjmcDashboardLiveMsgBubble .pjmc-dashboard-msg-icon{
    display:none !important;
}
#pjmcDashboardLiveMsgBubble .pjmc-dashboard-msg-image{
    display:block;
    width:100%;
    height:100%;
    object-fit:contain;
    position:relative;
    z-index:1;
    pointer-events:none;
}
#pjmcDashboardLiveMsgBadge{
    position:absolute;
    top:-3px;
    right:-3px;
    min-width:23px;
    height:23px;
    padding:0 6px;
    display:none;
    align-items:center;
    justify-content:center;
    border-radius:999px;
    background:#e53935;
    color:#fff;
    border:2px solid #fff;
    font:800 10px/1 Arial,Helvetica,sans-serif;
    box-shadow:0 3px 10px rgba(229,57,53,.35);
    z-index:2;
}
#pjmcDashboardLiveMsgBadge.pjmc-show{
    display:flex;
}
@media(max-width:600px){
    #pjmcDashboardLiveMsgBubble{
        right:14px;
        bottom:calc(84px + env(safe-area-inset-bottom));
        width:70px;
        height:70px;
    }
}
</style>

<a
    id="pjmcDashboardLiveMsgBubble"
    href="/firebase/firebase_msg.php"
    aria-label="Messages"
    title="Messages"
>
    <img
        src="/uploads/msg-button.png"
        class="pjmc-dashboard-msg-image"
        alt="Chat"
    >
    <span id="pjmcDashboardLiveMsgBadge" aria-live="polite"></span>
</a>

<script type="module">
(function(){
    'use strict';

    if(window.__PJMC_DASHBOARD_LIVE_MSG_BUBBLE__) return;
    window.__PJMC_DASHBOARD_LIVE_MSG_BUBBLE__ = true;

    const myStudentId = <?=json_encode((string)$student_id)?>;
    const myUid = 'student_' + String(myStudentId);

    const studentIds = <?=json_encode(
        $pjmcDashboardMsgStudentIds,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    )?>;

    const bubble = document.getElementById('pjmcDashboardLiveMsgBubble');
    const badge = document.getElementById('pjmcDashboardLiveMsgBadge');

    if(!bubble || !badge) return;

    const FIREBASE_CONFIG = {
        apiKey: "AIzaSyClvEv5P_Y6G0Ed_OAvEmmp3J4XUzjS3hY",
        authDomain: "pjmc-live-chat.firebaseapp.com",
        projectId: "pjmc-live-chat",
        storageBucket: "pjmc-live-chat.firebasestorage.app",
        messagingSenderId: "546258760061",
        appId: "1:546258760061:web:6e06c823534dde98721c14"
    };

    const FIREBASE_TOKEN_ENDPOINT = "/firebase/firebase_token.php";

    let auth = null;
    let db = null;
    let signInWithCustomToken = null;
    let collection = null;
    let query = null;
    let orderBy = null;
    let limit = null;
    let doc = null;
    let onSnapshot = null;

    const conversationStates = new Map();
    const unreadCounts = new Map();
    const messageUnsubscribers = new Map();
    const conversationUnsubscribers = [];

    function pairId(a,b){
        return [String(a),String(b)].sort().join('__');
    }

    function adminConversationId(){
        return 'admin__' + myUid;
    }

    function toMillis(value){
        try{
            return value && typeof value.toMillis === 'function'
                ? value.toMillis()
                : 0;
        }catch(_){
            return 0;
        }
    }

    function setBadge(total){
        const n = Math.max(0, Number(total) || 0);

        if(n <= 0){
            badge.textContent = '';
            badge.classList.remove('pjmc-show');
            bubble.setAttribute('aria-label','Messages');
            return;
        }

        badge.textContent = n > 99 ? '99+' : String(n);
        badge.classList.add('pjmc-show');
        bubble.setAttribute(
            'aria-label',
            String(n) + ' unread message' + (n === 1 ? '' : 's')
        );
    }

    function recompute(){
        let total = 0;

        unreadCounts.forEach(function(value){
            total += Math.max(0, Number(value) || 0);
        });

        setBadge(total);
    }

    async function firebaseLogin(){
        const response = await fetch(
            FIREBASE_TOKEN_ENDPOINT,
            {
                method:'GET',
                credentials:'same-origin',
                cache:'no-store'
            }
        );

        const raw = await response.text();
        let data;

        try{
            data = JSON.parse(raw);
        }catch(_){
            throw new Error(
                'Firebase token endpoint ने valid JSON नहीं दिया।'
            );
        }

        if(!data || !data.success || !data.token){
            throw new Error(
                data?.message || 'Firebase login failed.'
            );
        }

        const credential = await signInWithCustomToken(
            auth,
            data.token
        );

        if(
            !credential ||
            !credential.user ||
            credential.user.uid !== myUid
        ){
            throw new Error(
                'Firebase UID और PHP Student ID match नहीं कर रहे।'
            );
        }
    }

    function stopMessageListener(cid){
        const unsubscribe = messageUnsubscribers.get(cid);
        if(unsubscribe){
            try{ unsubscribe(); }catch(_){}
            messageUnsubscribers.delete(cid);
        }
    }

    function startMessageListener(cid){
        if(messageUnsubscribers.has(cid)) return;

        const unsubscribe = onSnapshot(
            query(
                collection(db,'conversations',cid,'messages'),
                orderBy('createdAt','desc'),
                limit(300)
            ),
            function(snapshot){
                const state = conversationStates.get(cid);

                if(!state || !state.exists){
                    unreadCounts.set(cid,0);
                    recompute();
                    return;
                }

                const conversation = state.data || {};
                const seenMs = toMillis(
                    conversation.lastSeenByStudentAt
                );

                let count = 0;

                snapshot.forEach(function(item){
                    const message = item.data() || {};
                    const createdMs = toMillis(
                        message.createdAt
                    );

                    if(
                        message.senderUid &&
                        message.senderUid !== myUid &&
                        createdMs > seenMs
                    ){
                        count++;
                    }
                });

                unreadCounts.set(cid,count);
                recompute();
            },
            function(){
                unreadCounts.set(cid,0);
                recompute();
            }
        );

        messageUnsubscribers.set(cid,unsubscribe);
    }

    function handleConversationSnapshot(cid,snapshot){
        if(!snapshot.exists()){
            conversationStates.set(cid,{
                exists:false,
                data:null
            });

            unreadCounts.set(cid,0);
            stopMessageListener(cid);
            recompute();
            return;
        }

        const data = snapshot.data() || {};

        conversationStates.set(cid,{
            exists:true,
            data:data
        });

        startMessageListener(cid);
    }

    /* PJMC notification badge: share the authenticated chat Firebase app.
       No new Firebase login, no write to notification content or read state.
       The SQL snapshot also includes un-migrated and pending notifications. */
    function startNotificationBadge(){
        const tile=document.getElementById('pjmcDashboardNotificationTile');
        const countBadge=document.getElementById('pjmcDashboardNotificationBadge');
        const unread=document.getElementById('pjmcDashboardNotificationUnread');
        const number=document.getElementById('pjmcDashboardNotificationNumber');
        const zero=document.getElementById('pjmcDashboardNotificationZero');
        const unavailable=document.getElementById('pjmcDashboardNotificationUnavailable');
        const widget=document.getElementById('pjmcDashboardNotificationWidgetCount');
        const stale=document.getElementById('pjmcDashboardNotificationStale');
        if(!tile || !countBadge || !unread || !number || !zero || !unavailable || !widget || !stale) return;
        let sqlRows=null, remoteRows=new Map(), remoteConfirmed=false;
        let stopped=false, busy=false, queued=false, failed=false, unsubscribe=null;
        let refreshTimer=null, expiryTimer=null, controller=null;
        let lastSignature=null, lastRefresh=0, serverOffset=0;
        let lastCount=<?= json_encode($notifyCount) ?>;
        function showCount(count){
            lastCount=count;
            const known=Number.isSafeInteger(count) && count>=0;
            const positive=known && count>0;
            countBadge.hidden=!positive;
            countBadge.textContent=positive?(count>99?'99+':String(count)):'';
            unread.hidden=!positive;
            number.textContent=positive?String(count):'0';
            zero.hidden=!known || count!==0;
            unavailable.hidden=known;
            widget.textContent=known?String(count):'—';
        }
        function showState(){
            const live=remoteConfirmed && !failed && sqlRows!==null && navigator.onLine;
            tile.dataset.syncState=live?'live':'unconfirmed';
            stale.hidden=live;
        }
        function timestampMs(value){
            return value && typeof value.toMillis==='function'?value.toMillis():0;
        }
        function render(){
            if(stopped) return;
            clearTimeout(expiryTimer);
            if(sqlRows===null){showCount(lastCount);showState();return;}
            const now=Date.now()+serverOffset;
            let nextExpiry=Infinity, count=0;
            for(const row of sqlRows){
                const remote=remoteRows.get(row.id);
                const expiry=remote && remote.expires>0
                    ? Math.min(row.expires_ms,remote.expires):row.expires_ms;
                if(expiry<=now) continue;
                nextExpiry=Math.min(nextExpiry,expiry);
                // Firestore read state wins only for a SQL-eligible existing ID.
                const read=remote?remote.read:row.is_read;
                if(!read) count++;
            }
            showCount(count);showState();
            if(Number.isFinite(nextExpiry)){
                expiryTimer=setTimeout(()=>{render();queueRefresh();},Math.max(50,Math.min(2147483647,nextExpiry-now+50)));
            }
        }
        function queueRefresh(){
            if(stopped) return;
            if(busy){queued=true;return;}
            clearTimeout(refreshTimer);
            refreshTimer=setTimeout(refreshSql,220);
        }
        async function refreshSql(){
            if(stopped || busy) return;
            busy=true;
            const requestController=new AbortController();controller=requestController;
            const timeout=setTimeout(()=>requestController.abort(),15000);
            try{
                const response=await fetch('dashboard.php?pjmc_notification_badge=1',{
                    method:'GET',credentials:'same-origin',cache:'no-store',redirect:'error',
                    headers:{Accept:'application/json'},signal:requestController.signal
                });
                if(!response.ok) throw new Error('Badge HTTP '+response.status);
                const data=await response.json();
                if(stopped) return;
                if(!data.success || String(data.student_id)!==String(myStudentId) || !Array.isArray(data.items)
                    || !Number.isFinite(data.server_now_ms)) throw new Error('Invalid badge snapshot');
                const ids=new Set();
                for(const row of data.items){
                    if(typeof row.id!=='string' || !/^[1-9][0-9]*$/.test(row.id) || ids.has(row.id)
                        || typeof row.is_read!=='boolean' || !Number.isFinite(row.expires_ms) || row.expires_ms<=0)
                        throw new Error('Invalid badge row');
                    ids.add(row.id);
                }
                sqlRows=data.items;
                serverOffset=data.server_now_ms-Date.now();
                lastRefresh=Date.now();failed=false;
                render();
            }catch(error){
                if(!stopped){failed=true;showState();}
            }finally{
                clearTimeout(timeout);
                if(controller===requestController) controller=null;
                busy=false;
                if(queued && !stopped){queued=false;queueRefresh();}
            }
        }
        function connect(){
            if(stopped || unsubscribe) return;
            if(!auth || auth.currentUser?.uid!==myUid){remoteConfirmed=false;showState();return;}
            try{
                unsubscribe=onSnapshot(collection(db,'pjmc_notification_inboxes',myUid,'items'),
                    {includeMetadataChanges:true},snapshot=>{
                    if(stopped || auth.currentUser?.uid!==myUid) return;
                    if(snapshot.metadata.fromCache || snapshot.metadata.hasPendingWrites){
                        remoteConfirmed=false;showState();return;
                    }
                    const next=new Map();
                    snapshot.forEach(item=>{
                        const d=item.data();
                        if(/^[1-9][0-9]*$/.test(item.id) && typeof d.isRead==='boolean'){
                            next.set(item.id,{read:d.isRead,expires:timestampMs(d.expiresAt),updated:timestampMs(d.updatedAt)});
                        }
                    });
                    const signature=JSON.stringify(Array.from(next.entries()).sort((a,b)=>a[0].localeCompare(b[0])));
                    const changed=!remoteConfirmed || signature!==lastSignature;
                    remoteRows=next;remoteConfirmed=true;lastSignature=signature;
                    // The new SQL snapshot verifies additions/deletions and legacy eligibility.
                    if(changed) queueRefresh();
                    render();
                },()=>{
                    unsubscribe=null;remoteConfirmed=false;showState();
                    // No recurring HTTP polling. Retry listener on next focus/online event.
                });
            }catch(_){remoteConfirmed=false;showState();}
        }
        function resume(){
            if(stopped) return;
            connect();
            if(Date.now()-lastRefresh>1000 || failed) queueRefresh();
        }
        window.addEventListener('online',resume);
        window.addEventListener('offline',()=>{remoteConfirmed=false;showState();});
        document.addEventListener('visibilitychange',()=>{if(!document.hidden){render();resume();}});
        window.addEventListener('pageshow',event=>{
            if(event.persisted){stopped=false;resume();}
        });
        window.addEventListener('pagehide',()=>{
            stopped=true;clearTimeout(refreshTimer);clearTimeout(expiryTimer);
            controller?.abort();
            if(unsubscribe){unsubscribe();unsubscribe=null;}
            remoteConfirmed=false;queued=false;
        });
        showState();
        // Keep the original server-rendered count until a validated response arrives.
        queueRefresh();connect();
    }

    async function startRealtime(){
        let notificationBadgeStarted=false;
        try{
            const appModule = await import(
                'https://www.gstatic.com/firebasejs/12.19.0/firebase-app.js'
            );

            const authModule = await import(
                'https://www.gstatic.com/firebasejs/12.19.0/firebase-auth.js'
            );

            const firestoreModule = await import(
                'https://www.gstatic.com/firebasejs/12.19.0/firebase-firestore.js'
            );

            const initializeApp = appModule.initializeApp;

            const getAuth = authModule.getAuth;

            signInWithCustomToken =
                authModule.signInWithCustomToken;

            const getFirestore =
                firestoreModule.getFirestore;

            collection = firestoreModule.collection;
            query = firestoreModule.query;
            orderBy = firestoreModule.orderBy;
            limit = firestoreModule.limit;
            doc = firestoreModule.doc;
            onSnapshot = firestoreModule.onSnapshot;

            const firebaseApp = initializeApp(
                FIREBASE_CONFIG,
                'pjmc-dashboard-live-msg'
            );

            auth = getAuth(firebaseApp);
            db = getFirestore(firebaseApp);

            await firebaseLogin();

            try { startNotificationBadge(); notificationBadgeStarted=true; }
            catch (notificationError) { console.warn('PJMC notification badge:',notificationError); }

            /* ---------------------------------------------
               1. Student -> Admin
               --------------------------------------------- */
            const adminCid = adminConversationId();

            conversationUnsubscribers.push(
                onSnapshot(
                    doc(
                        db,
                        'conversations',
                        adminCid
                    ),
                    function(snapshot){
                        handleConversationSnapshot(
                            adminCid,
                            snapshot
                        );
                    },
                    function(){
                        conversationStates.set(
                            adminCid,
                            {exists:false,data:null}
                        );
                        unreadCounts.set(adminCid,0);
                        stopMessageListener(adminCid);
                        recompute();
                    }
                )
            );

            /* ---------------------------------------------
               2. Student -> Student
               Only existing/approved conversation docs
               can start the message listener.
               --------------------------------------------- */
            studentIds.forEach(function(studentId){
                const cid = pairId(
                    myUid,
                    'student_' + String(studentId)
                );

                conversationUnsubscribers.push(
                    onSnapshot(
                        doc(
                            db,
                            'conversations',
                            cid
                        ),
                        function(snapshot){
                            handleConversationSnapshot(
                                cid,
                                snapshot
                            );
                        },
                        function(){
                            conversationStates.set(
                                cid,
                                {exists:false,data:null}
                            );
                            unreadCounts.set(cid,0);
                            stopMessageListener(cid);
                            recompute();
                        }
                    )
                );
            });

        }catch(error){
            console.warn(
                'PJMC dashboard live message bubble:',
                error
            );
            setBadge(0);
        } finally {
            if(!notificationBadgeStarted){
                try { startNotificationBadge(); }
                catch (notificationError) { console.warn('PJMC notification badge:',notificationError); }
            }
        }
    }

    if(document.readyState === 'loading'){
        document.addEventListener(
            'DOMContentLoaded',
            startRealtime,
            {once:true}
        );
    }else{
        startRealtime();
    }

})();
</script>


<!-- =========================================================
     STUDENT DASHBOARD OPEN -> ADMIN FCM NOTIFICATION
     IMPORTANT:
     - This is an isolated addition only.
     - Existing Dashboard/session/Firebase/UI code is untouched.
     - Every time this Dashboard page is shown, Admin is notified.
     - No sessionStorage/localStorage limit is used.
     ========================================================= -->
<script>
(function(){

    const studentId = <?= (int)$student['id'] ?>;

    const studentName = <?= json_encode(
        (string)($student['student_name'] ?? 'Student'),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ) ?>;

    async function notifyAdminDashboardOpen(){

        try{

            const payload = {
                title: studentName,
                body: studentName + ' ने Dashboard खोला है',
                cid: 'admin__student_' + studentId,
                type: 'dashboard_open',
                messageId: 'dashboard_open_' + studentId + '_' + Date.now()
            };

            const response = await fetch('../firebase/firebase_msg_notify.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(payload),
                cache: 'no-store',
                keepalive: true
            });

            const raw = await response.text();

            try{
                const data = JSON.parse(raw);

                if(!data.success){
                    console.warn(
                        'Dashboard open admin notification failed:',
                        data
                    );
                }

            }catch(parseError){
                console.warn(
                    'Dashboard open admin notification response invalid:',
                    raw.substring(0,300)
                );
            }

        }catch(error){

            /*
             * IMPORTANT:
             * Notification failure must NEVER break Dashboard.
             */
            console.warn(
                'Dashboard open admin notification failed:',
                error
            );

        }
    }

    /*
     * pageshow fires on every real page show, including a page restored
     * from browser/WebView back-forward cache. Therefore no 30-day login
     * session check or one-time flag is used here.
     */
    window.addEventListener('pageshow', function(){

        /* Give the Dashboard a tiny moment to finish rendering. */
        setTimeout(function(){
            notifyAdminDashboardOpen();
        }, 150);

    });

})();
</script>
<?php
require_once __DIR__ . '/video_offer_widget.php';
?>


<!-- =========================================================
     PJMC STUDENT DASHBOARD: WATER WAVE PRESS HANDLER
     Pointer/touch/keyboard press only; click and form behavior untouched.
     ========================================================= -->
<script id="pjmc-dashboard-water-wave-script">
(function(){
    'use strict';

    if (window.__PJMC_DASHBOARD_WATER_WAVE__) return;
    window.__PJMC_DASHBOARD_WATER_WAVE__ = true;

    const selector = [
        'button',
        'a.btn',
        'a[class*="btn"]',
        'a.card-box',
        'a.policy-link',
        'a.contact-number',
        '.toggle-eye'
    ].join(',');

    const controls = Array.from(document.querySelectorAll(selector))
        .filter(function(el){
            return !el.classList.contains('profile-photo-button');
        });
    const pressedControls = new Set();

    function press(control){
        if (!control || control.disabled) return;
        control.classList.add('pjmc-wave-target','pjmc-wave-active');
        pressedControls.add(control);
    }

    function release(control){
        if (!control) return;
        control.classList.remove('pjmc-wave-active');
        pressedControls.delete(control);
    }

    function releaseAll(){
        pressedControls.forEach(function(control){
            control.classList.remove('pjmc-wave-active');
        });
        pressedControls.clear();
    }

    controls.forEach(function(control){
        control.classList.add('pjmc-wave-target');

        control.addEventListener('pointerdown',function(event){
            if (event.isPrimary === false) return;
            if (event.pointerType === 'mouse' && event.button !== 0) return;
            press(control);
        },{passive:true});

        control.addEventListener('pointerleave',function(event){
            if (event.pointerType === 'mouse') release(control);
        });

        control.addEventListener('keydown',function(event){
            if ((event.key === ' ' || event.key === 'Enter') && !event.repeat){
                press(control);
            }
        });

        control.addEventListener('keyup',function(event){
            if (event.key === ' ' || event.key === 'Enter') release(control);
        });

        control.addEventListener('blur',function(){
            release(control);
        });
    });

    /* Release safely even when the pointer is lifted outside the control. */
    document.addEventListener('pointerup',releaseAll,true);
    document.addEventListener('pointercancel',releaseAll,true);
    window.addEventListener('blur',releaseAll);
})();
</script>

<!-- PJMC STUDENT LIVE CLOCK: isolated timer, independent of heartbeat/restrictions -->
<script id="pjmcStudentDashboardLiveClockScript">
(function () {
    'use strict';
    const root = document.getElementById('pjmcStudentDashboardLiveClock');
    if (!root) return;
    const dateEl = root.querySelector('.pjmc-sdc-date');
    const periodEl = root.querySelector('.pjmc-sdc-period');
    const digits = Array.from(root.querySelectorAll('.pjmc-sdc-digit'));
    const serverEpoch = Number(root.dataset.serverEpoch) * 1000;
    // Approximate server-time offset initialized once, no recurring HTTP requests.
    const offset = Number.isFinite(serverEpoch) && serverEpoch > 0 ? serverEpoch - Date.now() : 0;
    const weekdays = ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];
    const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
    const pad = n => String(n).padStart(2, '0');
    let timer;
    function updateDigit(digit, next, animate) {
        const value = digit.querySelector('.pjmc-sdc-value');
        if (value.textContent === next) return;
        const old = value.textContent;
        digit.classList.remove('pjmc-sdc-flipping');
        if (animate) {
            digit.querySelector('.pjmc-sdc-flap-top span').textContent = old;
            digit.querySelector('.pjmc-sdc-flap-bottom span').textContent = next;
        }
        value.textContent = next;
        if (animate) {
            void digit.offsetWidth;
            digit.classList.add('pjmc-sdc-flipping');
        }
    }
    digits.forEach(function (digit) {
        digit.addEventListener('animationend', function (event) {
            if (event.animationName === 'pjmcSdcFlipBottom') {
                digit.classList.remove('pjmc-sdc-flipping');
            }
        });
    });
    function tick(animate) {
        clearTimeout(timer);
        // IST has a fixed UTC+05:30 offset and no daylight-saving changes.
        const current = Date.now() + offset;
        const ist = new Date(current + 330 * 60000);
        const hour = ist.getUTCHours();
        const values = {h:pad(hour % 12 || 12), i:pad(ist.getUTCMinutes()), s:pad(ist.getUTCSeconds())};
        const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        digits.forEach(digit => updateDigit(digit, values[digit.dataset.unit], animate && !reduce));
        const day = pad(ist.getUTCDate());
        const month = ist.getUTCMonth();
        const year = ist.getUTCFullYear();
        const isoDate = year + '-' + pad(month+1) + '-' + day;
        if (dateEl.dateTime !== isoDate) {
            dateEl.dateTime = isoDate;
            dateEl.textContent = weekdays[ist.getUTCDay()] + ', ' + day + ' ' + months[month] + ' ' + year;
        }
        const period = hour >= 12 ? 'PM' : 'AM';
        if (periodEl.textContent !== period) periodEl.textContent = period;
        if (!document.hidden) timer = setTimeout(function () { tick(true); }, 1000 - (current % 1000) + 10);
    }
    document.addEventListener('visibilitychange', function () { tick(false); });
    window.addEventListener('pageshow', function () { tick(false); });
    tick(false);
})();
</script>

<script>
(() => {
    const details = document.getElementById('pjmc-student-details');
    if (!details) return;
    function closeStudentInfo() { details.open = false; }
    window.addEventListener('pagehide', closeStudentInfo);
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) closeStudentInfo();
    });
})();
</script>

</body>

</html>
