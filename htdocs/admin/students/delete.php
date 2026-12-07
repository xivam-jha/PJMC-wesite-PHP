<?php
error_reporting(E_ALL);
ini_set('display_errors', '0');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

require_once('../../config.php');

$id = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    $_SESSION['error'] = 'Invalid Student ID.';
    header('Location: index.php');
    exit;
}

/* ---------------------------------------------------------
   REQUIRE ONE-TIME ADMIN VERIFICATION
--------------------------------------------------------- */
$verified = (
    isset($_SESSION['security_verified']) &&
    $_SESSION['security_verified'] === true &&
    isset($_SESSION['security_verified_time']) &&
    (time() - (int)$_SESSION['security_verified_time']) <= 300
);

if (!$verified) {
    unset($_SESSION['security_verified'], $_SESSION['security_verified_time']);
    $_SESSION['error'] = 'Admin Password Verification Required.';
    header('Location: index.php');
    exit;
}

unset($_SESSION['security_verified'], $_SESSION['security_verified_time']);

try {
    $stmt = $conn->prepare('SELECT id, student_name, photo FROM students WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$student) {
        $_SESSION['error'] = 'Student Not Found.';
        header('Location: index.php');
        exit;
    }

    $conn->beginTransaction();

    /*
     * Delete every child row in the current database that explicitly
     * belongs to this student. This avoids hard-coding a fragile list
     * of module tables and prevents FK failures when new modules are added.
     */
    $tableStmt = $conn->query("SHOW TABLES");
    $tables = $tableStmt ? $tableStmt->fetchAll(PDO::FETCH_COLUMN) : [];

    foreach ($tables as $table) {
        if ($table === 'students') {
            continue;
        }

        $safeTable = str_replace('`', '``', $table);

        $colStmt = $conn->prepare("SHOW COLUMNS FROM `{$safeTable}` LIKE 'student_id'");
        $colStmt->execute();

        if (!$colStmt->fetch(PDO::FETCH_ASSOC)) {
            continue;
        }

        $del = $conn->prepare("DELETE FROM `{$safeTable}` WHERE student_id = ?");
        $del->execute([$id]);
    }

    $delete = $conn->prepare('DELETE FROM students WHERE id = ? LIMIT 1');
    $delete->execute([$id]);

    if ($delete->rowCount() !== 1) {
        throw new RuntimeException('Student could not be deleted.');
    }

    $conn->commit();

    /* Remove the student's stored photo after DB success. */
    if (!empty($student['photo'])) {
        $photoName = basename((string)$student['photo']);
        $photoPaths = [
            '../../uploads/students/' . $photoName,
            '../../uploads/' . $photoName,
            '../../assets/uploads/students/' . $photoName,
            '../../assets/uploads/' . $photoName,
        ];

        foreach ($photoPaths as $photoPath) {
            if (is_file($photoPath)) {
                @unlink($photoPath);
                break;
            }
        }
    }

    $_SESSION['success'] = 'Student deleted successfully.';
} catch (Throwable $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    error_log('Student delete error [ID ' . $id . ']: ' . $e->getMessage());
    $_SESSION['error'] = 'Student delete failed. Please try again.';
}

header('Location: index.php');
exit;
