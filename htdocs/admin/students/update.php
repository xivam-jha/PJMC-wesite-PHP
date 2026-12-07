<?php
/**
 * PJMC ERP - Student Profile Update
 * Upload to: /admin/students/update.php
 */

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0'); // Log server errors; don't expose SQL details to visitors.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

require_once __DIR__ . '/../../config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$id = (int)($_POST['id'] ?? 0);

if ($id <= 0) {
    $_SESSION['error'] = 'Invalid Student ID.';
    header('Location: index.php');
    exit;
}

$editUrl = 'edit.php?id=' . $id;

/* ---------------------------------------------------------
   FORM DATA
--------------------------------------------------------- */
$student_name   = trim((string)($_POST['student_name'] ?? ''));
$father_name    = trim((string)($_POST['father_name'] ?? ''));
$mother_name    = trim((string)($_POST['mother_name'] ?? ''));
$class          = trim((string)($_POST['class'] ?? ''));
$section        = trim((string)($_POST['section'] ?? ''));
$rollInput      = trim((string)($_POST['roll_no'] ?? ''));
$mobile         = trim((string)($_POST['mobile'] ?? ''));
$aadhaar_number = trim((string)($_POST['aadhaar_number'] ?? ''));
$dobInput       = trim((string)($_POST['dob'] ?? ''));
$gender         = trim((string)($_POST['gender'] ?? ''));
$address        = trim((string)($_POST['address'] ?? ''));
$admissionInput = trim((string)($_POST['admission_date'] ?? ''));
$fee_status     = trim((string)($_POST['fee_status'] ?? ''));
$status         = trim((string)($_POST['status'] ?? ''));

/* ---------------------------------------------------------
   ROLL NUMBER - empty becomes SQL NULL, not an empty string
--------------------------------------------------------- */
$roll_no = null;

if ($rollInput !== '') {
    if (!ctype_digit($rollInput)) {
        $_SESSION['error'] = 'Roll Number must contain digits only.';
        header('Location: ' . $editUrl);
        exit;
    }

    // MySQL INT (signed) maximum is 2147483647.
    $normalizedRoll = ltrim($rollInput, '0');
    $normalizedRoll = ($normalizedRoll === '') ? '0' : $normalizedRoll;

    if (
        strlen($normalizedRoll) > 10 ||
        (strlen($normalizedRoll) === 10 && strcmp($normalizedRoll, '2147483647') > 0)
    ) {
        $_SESSION['error'] = 'Roll Number is too large.';
        header('Location: ' . $editUrl);
        exit;
    }

    $roll_no = (int)$normalizedRoll;
}

/* ---------------------------------------------------------
   MOBILE / AADHAAR - empty allowed, as before
--------------------------------------------------------- */
$mobile = preg_replace('/[^0-9]/', '', $mobile);
$aadhaar_number = preg_replace('/[^0-9]/', '', $aadhaar_number);

if ($mobile !== '' && strlen($mobile) !== 10) {
    $_SESSION['error'] = 'Mobile Number must be exactly 10 digits or left blank.';
    header('Location: ' . $editUrl);
    exit;
}

if ($aadhaar_number !== '' && strlen($aadhaar_number) !== 12) {
    $_SESSION['error'] = 'Aadhaar Number must be exactly 12 digits or left blank.';
    header('Location: ' . $editUrl);
    exit;
}

/* ---------------------------------------------------------
   DATES - empty becomes SQL NULL; reject invalid dates
--------------------------------------------------------- */
$dob = null;
$admission_date = null;

foreach (['Date of Birth' => $dobInput, 'Admission Date' => $admissionInput] as $label => $dateValue) {
    if ($dateValue === '') {
        continue;
    }

    $parsed = DateTime::createFromFormat('!Y-m-d', $dateValue);

    if (!$parsed || $parsed->format('Y-m-d') !== $dateValue) {
        $_SESSION['error'] = $label . ' must be a valid date (YYYY-MM-DD).';
        header('Location: ' . $editUrl);
        exit;
    }

    if ($label === 'Date of Birth') {
        $dob = $dateValue;
    } else {
        $admission_date = $dateValue;
    }
}

/* ---------------------------------------------------------
   CHECK STUDENT & ENSURE PHOTO HISTORY TABLE EXISTS
--------------------------------------------------------- */
try {
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $get = $conn->prepare('SELECT `id`, `photo` FROM `students` WHERE `id` = ? LIMIT 1');
    $get->execute([$id]);
    $student = $get->fetch(PDO::FETCH_ASSOC);

    if (!$student) {
        $_SESSION['error'] = 'Student Not Found.';
        header('Location: index.php');
        exit;
    }

    // Matches the existing table/columns; old photos are never deleted.
    $conn->exec("
        CREATE TABLE IF NOT EXISTS `student_photo_history` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `student_id` INT NOT NULL,
            `photo` VARCHAR(255) NOT NULL,
            `uploaded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_student_id` (`student_id`),
            KEY `idx_uploaded_at` (`uploaded_at`)
        ) ENGINE=InnoDB
          DEFAULT CHARSET=utf8mb4
          COLLATE=utf8mb4_unicode_ci
    ");
} catch (Throwable $e) {
    error_log('PJMC student lookup/photo history error: ' . $e->getMessage());
    $_SESSION['error'] = 'Student data या Photo History लोड नहीं हो सका.';
    header('Location: index.php');
    exit;
}

$oldPhoto = trim((string)($student['photo'] ?? ''));
$photo = $oldPhoto;
$uploadDir = __DIR__ . '/../../uploads/students/';
$newPhoto = '';
$newPhotoPath = '';

/* ---------------------------------------------------------
   PHOTO UPLOAD - optional; JPG, JPEG, PNG, WEBP
--------------------------------------------------------- */
if (isset($_FILES['photo']) && is_array($_FILES['photo'])) {
    $uploadError = (int)($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($uploadError !== UPLOAD_ERR_NO_FILE) {
        if ($uploadError !== UPLOAD_ERR_OK) {
            $_SESSION['error'] = 'Photo upload में समस्या हुई. (Code: ' . $uploadError . ')';
            header('Location: ' . $editUrl);
            exit;
        }

        $tempFile = (string)($_FILES['photo']['tmp_name'] ?? '');
        $originalName = (string)($_FILES['photo']['name'] ?? '');
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        $mimeByExt = [
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'webp' => 'image/webp',
        ];

        if (!isset($mimeByExt[$ext])) {
            $_SESSION['error'] = 'सिर्फ JPG, JPEG, PNG और WEBP photo allowed है.';
            header('Location: ' . $editUrl);
            exit;
        }

        // Reject renamed non-image files and mismatched extensions.
        $imageInfo = ($tempFile !== '' && is_uploaded_file($tempFile))
            ? @getimagesize($tempFile)
            : false;

        if ($imageInfo === false || ($imageInfo['mime'] ?? '') !== $mimeByExt[$ext]) {
            $_SESSION['error'] = 'Invalid image file. कृपया असली JPG, PNG या WEBP photo चुनें.';
            header('Location: ' . $editUrl);
            exit;
        }

        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
            $_SESSION['error'] = 'Photo upload folder उपलब्ध नहीं है.';
            header('Location: ' . $editUrl);
            exit;
        }

        try {
            $newPhoto = date('YmdHis') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        } catch (Throwable $e) {
            $newPhoto = date('YmdHis') . '_' . uniqid('', true) . '.' . $ext;
        }

        $newPhotoPath = $uploadDir . $newPhoto;

        if (!move_uploaded_file($tempFile, $newPhotoPath)) {
            $_SESSION['error'] = 'नई photo save नहीं हो सकी.';
            header('Location: ' . $editUrl);
            exit;
        }

        $photo = $newPhoto;
    }
}

/* ---------------------------------------------------------
   TRANSACTION: HISTORY + STUDENT UPDATE
--------------------------------------------------------- */
try {
    $conn->beginTransaction();

    // Only save an existing non-default old photo to history.
    if ($newPhoto !== '' && $oldPhoto !== '') {
        $oldBaseName = basename($oldPhoto);
        $oldPhotoPath = $uploadDir . $oldBaseName;
        $isDefaultPhoto = in_array(strtolower($oldBaseName), [
            'default.png', 'default.jpg', 'default.jpeg', 'default.webp'
        ], true);

        if (!$isDefaultPhoto && $oldPhoto === $oldBaseName && is_file($oldPhotoPath)) {
            $historyStmt = $conn->prepare('
                INSERT INTO `student_photo_history` (`student_id`, `photo`, `uploaded_at`)
                VALUES (:student_id, :photo, NOW())
            ');
            $historyStmt->execute([
                ':student_id' => $id,
                ':photo' => $oldPhoto,
            ]);
        }
    }

    $sql = '
        UPDATE `students` SET
            `student_name`   = :student_name,
            `father_name`    = :father_name,
            `mother_name`    = :mother_name,
            `class`          = :class,
            `section`        = :section,
            `roll_no`        = :roll_no,
            `mobile`         = :mobile,
            `aadhaar_number` = :aadhaar_number,
            `dob`            = :dob,
            `gender`         = :gender,
            `address`        = :address,
            `photo`          = :photo,
            `admission_date` = :admission_date,
            `fee_status`     = :fee_status,
            `status`         = :status
        WHERE `id` = :id
    ';

    $stmt = $conn->prepare($sql);

    $values = [
        ':student_name'   => $student_name,
        ':father_name'    => $father_name,
        ':mother_name'    => $mother_name,
        ':class'          => $class,
        ':section'        => $section,
        ':roll_no'        => $roll_no,
        ':mobile'         => $mobile,
        ':aadhaar_number' => $aadhaar_number,
        ':dob'            => $dob,
        ':gender'         => $gender,
        ':address'        => $address,
        ':photo'          => $photo,
        ':admission_date' => $admission_date,
        ':fee_status'     => $fee_status,
        ':status'         => $status,
        ':id'             => $id,
    ];

    foreach ($values as $parameter => $value) {
        $type = ($value === null) ? PDO::PARAM_NULL
            : (($parameter === ':id' || $parameter === ':roll_no') ? PDO::PARAM_INT : PDO::PARAM_STR);

        $stmt->bindValue($parameter, $value, $type);
    }

    $stmt->execute();
    $conn->commit();

    $_SESSION['success'] = 'Student Updated Successfully.';
} catch (Throwable $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    // Delete only the newly uploaded orphan file; never the old photo.
    if ($newPhotoPath !== '' && is_file($newPhotoPath)) {
        @unlink($newPhotoPath);
    }

    error_log('PJMC student update error for ID ' . $id . ': ' . $e->getMessage());
    $_SESSION['error'] = 'Student Update Failed. Database fields और server error log जाँचें.';
}

header('Location: index.php');
exit;
