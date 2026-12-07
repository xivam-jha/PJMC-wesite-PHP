<?php
session_name('PJMC_STUDENT_SESSION');
session_start();

if (!isset($_SESSION['student_id'])) {
    header("Location: /student/login.php");
    exit;
}
?>

<!DOCTYPE html>
<html lang="hi">
<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>PJMC Chat</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: #f4f7fb;
    font-family: Arial, sans-serif;
}

.chat-maintenance {
    min-height: 100vh;
    min-height: 100dvh;
    display: flex;
    justify-content: center;
    align-items: center;
    padding: 20px 20px 110px;
}

.maintenance-card {
    max-width: 550px;
    width: 100%;
    background: #ffffff;
    border: none;
    border-radius: 25px;
    box-shadow: 0 10px 30px rgba(0,0,0,.10);
    padding: 35px 25px;
    text-align: center;
}

.maintenance-icon {
    font-size: 75px;
    color: #0d6efd;
    margin-bottom: 20px;
}

.maintenance-card h2 {
    font-size: 25px;
    font-weight: bold;
    margin-bottom: 20px;
}

.maintenance-card h3 {
    font-size: 21px;
    font-weight: bold;
    margin-bottom: 15px;
    color: #344054;
}

.maintenance-card p {
    font-size: 16px;
    color: #555;
    line-height: 28px;
}

.maintenance-button {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: 10px;
    margin-top: 20px;
    padding: 12px 25px;
    font-size: 16px;
    font-weight: 600;
    color: white;
    background: #0d6efd;
    border-radius: 14px;
    text-decoration: none;
}

.maintenance-button:hover {
    background: #0b5ed7;
    color: white;
}

</style>

</head>

<body>

<main class="chat-maintenance">

    <div class="maintenance-card">

        <div class="maintenance-icon">

            <i class="fa-solid fa-screwdriver-wrench"></i>

        </div>

        <h2>🚧 Feature Under Development</h2>

        <h3>PJMC Chat</h3>

        <p>

            <strong>Chat सुविधा पर अभी कार्य चल रहा है।</strong>

            <br><br>

            हम आपके लिए Chat System को और बेहतर,
            सुरक्षित एवं सुविधाजनक बना रहे हैं।

            <br><br>

            कृपया कुछ समय प्रतीक्षा करें।
            यह सुविधा बहुत जल्द उपलब्ध होगी।

            <br><br>

            आपको हुई असुविधा के लिए हमें खेद है।

        </p>

        <a href="/student/dashboard.php"
           class="maintenance-button">

            <i class="fa-solid fa-arrow-left"></i>

            Back to Dashboard

        </a>

    </div>

</main>

<!-- Common Fixed Bottom Navigation -->

<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/student/bottom_nav.php';
?>

<script src="/student/global-language.js"></script>

</body>
</html>