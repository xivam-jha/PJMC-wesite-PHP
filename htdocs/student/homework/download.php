<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

/*
=========================================================
PJMC STUDENT ERP
Homework PDF Download

File:
student/homework/download.php
=========================================================
*/

/*
=========================================================
STUDENT SESSION
=========================================================
*/

if (session_status() === PHP_SESSION_NONE) {

    session_name('PJMC_STUDENT_SESSION');

    session_start();
}

/*
=========================================================
LOGIN CHECK
=========================================================
*/

if (!isset($_SESSION['student_id'])) {

    header("Location: ../login.php");
    exit;
}

/*
=========================================================
DATABASE
=========================================================
*/

require_once("../../config.php");

/*
=========================================================
HOMEWORK ID
=========================================================
*/

$id = isset($_GET['id'])
    ? (int)$_GET['id']
    : 0;

if ($id <= 0) {

    http_response_code(400);
    die("Invalid Homework ID.");
}

/*
=========================================================
STUDENT
=========================================================
*/

$studentId = (int)$_SESSION['student_id'];

/*
=========================================================
GET HOMEWORK
=========================================================
*/

$stmt = $conn->prepare("
    SELECT
        id,
        class,
        pdf_file
    FROM homework
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$id]);

$homework = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$homework) {

    http_response_code(404);
    die("Homework Not Found.");
}

/*
=========================================================
GET STUDENT CLASS
=========================================================
*/

$stmt = $conn->prepare("
    SELECT class
    FROM students
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$studentId]);

$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {

    http_response_code(403);
    die("Student Not Found.");
}

/*
=========================================================
CHECK STUDENT CLASS ACCESS
=========================================================

Supports both:
- A single assigned class: 8
- Multiple assigned classes: 8,9,10 or 8, 9, 10

The student must match one complete class value. This is consistent
with the multi-class visibility logic on the homework subject page.
=========================================================
*/

$studentClass = trim((string)($student['class'] ?? ''));
$homeworkClassValue = (string)($homework['class'] ?? '');

// Remove whitespace around/between comma-separated class values.
$homeworkClassValue = preg_replace('/\s+/', '', trim($homeworkClassValue));

$allowedClasses = ($homeworkClassValue !== '')
    ? explode(',', $homeworkClassValue)
    : [];

if (
    $studentClass === '' ||
    !in_array($studentClass, $allowedClasses, true)
) {

    http_response_code(403);
    die("You are not authorized to download this file.");
}

/*
=========================================================
PDF CHECK
=========================================================
*/

if (empty($homework['pdf_file'])) {

    http_response_code(404);
    die("PDF file is not available.");
}

/*
=========================================================
FILE NAME
=========================================================
*/

$fileName = basename((string)$homework['pdf_file']);

if ($fileName === '' || $fileName === '.' || $fileName === '..') {

    http_response_code(404);
    die("PDF file is not available.");
}

/*
=========================================================
FILE PATH
=========================================================
*/

$filePath = __DIR__ . "/../../uploads/homework/" . $fileName;

/*
=========================================================
FILE EXISTS
=========================================================
*/

if (!is_file($filePath) || !is_readable($filePath)) {

    http_response_code(404);
    die("PDF file not found.");
}

/*
=========================================================
DOWNLOAD HEADERS
=========================================================
*/

// Prevent filename characters from breaking the HTTP header.
$headerFileName = str_replace(["\r", "\n", '"'], ['', '', "'"], $fileName);

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $headerFileName . '"');
header('Content-Length: ' . filesize($filePath));
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

/*
=========================================================
OUTPUT FILE
=========================================================
*/

readfile($filePath);
exit;
