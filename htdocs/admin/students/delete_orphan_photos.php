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

$files = $_POST['files'] ?? [];

if (!is_array($files)) {
    $files = [];
}

$files = array_values(array_unique(array_filter(
    array_map(
        function($file){
            return basename((string)$file);
        },
        $files
    ),
    function($file){
        return $file !== '';
    }
)));

if (empty($files)) {
    $_SESSION['error'] = "कोई orphan file select नहीं की गई.";
    header("Location: photo_orphan_cleanup.php");
    exit;
}

try {

    /* =====================================================
       Build protected filename sets.
       A file referenced by either current profile photo
       or photo history is NEVER deleted.
    ===================================================== */

    $protected = [];

    $stmt = $conn->query("
        SELECT photo
        FROM students
        WHERE photo IS NOT NULL AND TRIM(photo) <> ''
    ");

    if ($stmt) {
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $name = basename((string)$row['photo']);
            if ($name !== '') {
                $protected[$name] = true;
            }
        }
    }

    $stmt = $conn->query("
        SELECT photo
        FROM student_photo_history
        WHERE photo IS NOT NULL AND TRIM(photo) <> ''
    ");

    if ($stmt) {
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $name = basename((string)$row['photo']);
            if ($name !== '') {
                $protected[$name] = true;
            }
        }
    }

    $dir = realpath(__DIR__ . "/../../uploads/students");

    if (!$dir || !is_dir($dir)) {
        throw new RuntimeException("Photo upload folder नहीं मिला.");
    }

    $deleted = 0;
    $freedBytes = 0;
    $skipped = 0;

    foreach ($files as $fileName) {

        if (isset($protected[$fileName])) {
            $skipped++;
            continue;
        }

        $fullPath =
            $dir .
            DIRECTORY_SEPARATOR .
            $fileName;

        if (!is_file($fullPath)) {
            $skipped++;
            continue;
        }

        $ext = strtolower(
            pathinfo($fileName, PATHINFO_EXTENSION)
        );

        if (!in_array(
            $ext,
            ['jpg','jpeg','png','webp','gif'],
            true
        )) {
            $skipped++;
            continue;
        }

        $size = filesize($fullPath);

        if ($size === false) {
            $size = 0;
        }

        if (@unlink($fullPath)) {

            $deleted++;
            $freedBytes += (int)$size;

        } else {

            $skipped++;

        }

    }

    $_SESSION['success'] =
        $deleted .
        " orphan photo files delete हुईं। " .
        number_format($freedBytes / (1024 * 1024), 2) .
        " MB storage खाली हुआ।";

    if ($skipped > 0) {
        $_SESSION['error'] =
            $skipped .
            " file(s) safety check या missing file की वजह से delete नहीं हुईं।";
    }

} catch (Throwable $e) {

    $_SESSION['error'] =
        "Orphan cleanup failed: " .
        $e->getMessage();
}

header("Location: photo_orphan_cleanup.php");
exit;

?>
