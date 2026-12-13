<?php

session_start();

require_once("../config.php");

if ($_SERVER["REQUEST_METHOD"] != "POST") {
    header("Location: login.php");
    exit;
}

$username = trim($_POST['username'] ?? '');
$password = trim($_POST['password'] ?? '');

if (empty($username) || empty($password)) {

    $_SESSION['error'] = "Please enter username and password.";

    header("Location: login.php");
    exit;
}

try {

    $stmt = $conn->prepare("
        SELECT *
        FROM admins
        WHERE username = :username
        LIMIT 1
    ");

    $stmt->bindParam(":username", $username);

    $stmt->execute();

    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($admin) {

        if ($password == $admin['password']) {

            if (isset($admin['status']) && $admin['status'] != 1) {

                $_SESSION['error'] = "Your account is inactive.";

                header("Location: login.php");
                exit;
            }

            $_SESSION['admin_id'] = $admin['id'];

            $_SESSION['admin_username'] = $admin['username'];

            if (isset($admin['name'])) {
                $_SESSION['admin_name'] = $admin['name'];
            }

            header("Location: dashboard.php");
            exit;

        } else {

            $_SESSION['error'] = "Invalid Username or Password.";

            header("Location: login.php");
            exit;
        }

    } else {

        $_SESSION['error'] = "Invalid Username or Password.";

        header("Location: login.php");
        exit;
    }

} catch (PDOException $e) {

    die("Error : " . $e->getMessage());

}
?>