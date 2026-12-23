<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../login.php");
    exit;
}

require_once("../../config.php");

$studentId = (int)($_POST['student_id'] ?? 0);
$ids = $_POST['ids'] ?? [];

if ($studentId <= 0 || !is_array($ids)) {
    $_SESSION['error'] = "Invalid Photo History.";
    header("Location: photo_history.php?student_id=" . $studentId);
    exit;
}

$ids = array_values(array_unique(array_filter(
    array_map('intval', $ids),
    function($id){ return $id > 0; }
)));

if (empty($ids)) {
    $_SESSION['error'] = "कोई photo select नहीं की गई.";
    header("Location: photo_history.php?student_id=" . $studentId);
    exit;
}

try {

    /* Current profile photo को कभी history deletion से नहीं हटाएँगे. */
    $studentStmt = $conn->prepare("
        SELECT photo
        FROM students
        WHERE id = ?
        LIMIT 1
    ");
    $studentStmt->execute([$studentId]);

    $student = $studentStmt->fetch(PDO::FETCH_ASSOC);

    if (!$student) {
        throw new RuntimeException("Student Not Found.");
    }

    $currentPhoto = basename((string)($student['photo'] ?? ''));

    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    $params = array_merge([$studentId], $ids);

    $stmt = $conn->prepare("
        SELECT id, photo
        FROM student_photo_history
        WHERE student_id = ?
          AND id IN ($placeholders)
    ");
    $stmt->execute($params);

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($rows)) {
        throw new RuntimeException("चयनित Photo History नहीं मिली.");
    }

    $conn->beginTransaction();

    $deleteStmt = $conn->prepare("
        DELETE FROM student_photo_history
        WHERE student_id = ?
          AND id = ?
        LIMIT 1
    ");

    $deletedCount = 0;
    $files = [];

    foreach ($rows as $row) {

        $photoName = basename((string)$row['photo']);

        if ($currentPhoto !== '' && $photoName === $currentPhoto) {
            continue;
        }

        $deleteStmt->execute([
            $studentId,
            (int)$row['id']
        ]);

        if ($deleteStmt->rowCount() === 1) {

            $deletedCount++;

            $files[] = "../../uploads/students/" . $photoName;
        }
    }

    $conn->commit();

    foreach ($files as $file) {

        if (is_file($file)) {
            @unlink($file);
        }
    }

    $_SESSION['success'] =
        $deletedCount .
        " पुरानी photo सफलतापूर्वक delete कर दी गई।";

} catch (Throwable $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    $_SESSION['error'] = "Photo delete failed: " . $e->getMessage();
}

header("Location: photo_history.php?student_id=" . $studentId);
exit;

?>
