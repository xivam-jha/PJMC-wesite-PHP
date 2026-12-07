<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* =========================================================
   ADMIN LOGIN
   ========================================================= */

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../login.php");
    exit;
}

require_once("../../config.php");


/* =========================================================
   HELPER
   ========================================================= */

function h($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}


/* =========================================================
   FIREBASE CONFIGURATION
   ========================================================= */

$firebaseProjectId =
    "pjmc-student";

$firebaseClientEmail =
    "firebase-adminsdk-fbsvc@pjmc-student.iam.gserviceaccount.com";


$firebasePrivateKey = <<<'PRIVATE_KEY'
-----BEGIN PRIVATE KEY-----
MIIEvQIBADANBgkqhkiG9w0BAQEFAASCBKcwggSjAgEAAoIBAQCtSMqRbiA3Xr7X
paHXnKjQ7DhiBzqNcCnaOhPVEYpqRziNoRXfYFlqES+qhbIt/snoB72FUFai9LLa
F8Q0k0IWwrvLLybT3oqR+AREnPu5rOBBylYn2FQzJgh0wAWV6jyhpssBsJWvDVHj
2r6y4Rs2K3X3PNEB2yJuOekyunK0G8t7P/yMt11/psYzJHGMvyTTal8fIaOz0DSE
zt75+yLhrMP70dUd1VLOFWyWZ45ImL5VuT/++kK7H5UJhb2mF2i06H/4Wl1T+VD6
JJEqV8BzgL1UtLki40nkJP0YUcVYn4xOPO5+UxzPFHAVpYQFAi9Qkd/tsHxZjNwY
sdYB0XLRAgMBAAECggEAASJXBJIH4xLjPQA2FaYeZv0nzpDxa7nwZS+wf+pRKYpJ
KwijDvLnjOmbQjKFMLbAYazUy0fEBGWlesbRa35r/iAEyIL4ziXQin1pAj20ilHg
xx901kaMwQeyghicZL97aXuw7BQ4u5RCzSLqMPunEOECkPVggRKLCHWHsqO8otQB
u7XlVHlbwuMozl8c5dFWB/ZeqeSG5/4mysCcarmZp574Rl4uvnn9vHGPK/2AOnxA
yYfsEjdx3T4RDY0DdFQke10xME/3nTHGg37cbC2rHQes+NllYFF5PWKFsFTBYAXW
vvKHeCe6O7Eoe21h2J1ikA9tGgEyMDGuOIooX24MoQKBgQDccACIDr8vsYYB2Y5+
vgL/HeEVzeVYdOv6kRy3uLyVr9bUxwkqqGipyy06gOgXFqLYT5oHVOVKZVvWRmgR
IJSleJf916ciKmnSRrz96FTiIyLZ2qiunIHSIrrUv5TnY3/VZU+S7/Q3EkD+I8JV
mS06Cp498gJ35dAsYVYTiO8EsQKBgQDJPWDtdrt/iQS2dJDToK1kPBrC8zJXsUxG
10rzd2VXnBINSx2SYP34w3epriT0IEDcaskbHQkY5jy5W6OoXQSlw3c7qZ2HPEb3
9JIJLnxMDGFRsBBO4e7+A25ds2BZJb/NHrNw224SNjH5mL5GtM4Gpq5XiIn7HiJF
kvM39PVYIQKBgCweqqyQrwlfsZ+bKJ8LbtQa6dsQW6/prvV2p9XJvs0C5a+uqpIE
JPae+M110X4VhMBgpkaDYmUShmALtXaAG+BGk701tXjsHkP87oSvRJYCTE5oKkzQ
fFdPpi9ArQ/m5UYTwep55lpDaAi1pYa2Ysv0Jhnl30KaF6FaVf0Q8i3xAoGAAr7B
mbuq5xx5YfvJFfn1I47mVo52u1eB0N2S+itAyKcqX+AMcTi9fi08bqYffu0JtXgH
ckU9IIfTgDvNybgrHg/Cip/PtE6QMUW20EVAENGCaljagBj456IoWULfJ5gqO6QV
ko6Lu9fdaqg4wEIrJVAUxMDqEPDiSsysYLEIv8ECgYEA2pjojzhGys75NbsWXZqh
Ocujyq9/UCICFyY9/HqSo/u5DshjewLLWWO7ixNCtH4wYYOIG+aj82F9nj0lxJGM
rkwFG8n21DlRBtkjm1bFKjohXnmD1s8sSOvTPeyMTK/6wBgTdxY7VIEt/cjRP8YE
E6NBV+iZS/+gql74rqGtY4o=
-----END PRIVATE KEY-----
PRIVATE_KEY;


$firebaseTokenUri =
    "https://oauth2.googleapis.com/token";


/* =========================================================
   BASE64 URL ENCODE
   ========================================================= */

function base64UrlEncode($data)
{
    return rtrim(
        strtr(
            base64_encode($data),
            '+/',
            '-_'
        ),
        '='
    );
}


/* =========================================================
   GET FIREBASE ACCESS TOKEN
   ========================================================= */

function getFirebaseAccessToken(
    $clientEmail,
    $privateKey,
    $tokenUri
) {

    if (
        empty($clientEmail) ||
        empty($privateKey)
    ) {

        throw new Exception(
            "Firebase credentials configure नहीं हैं।"
        );
    }


    $privateKey =
        trim(
            str_replace(
                '\n',
                "\n",
                $privateKey
            )
        );


    $now = time();


    $header =
        base64UrlEncode(
            json_encode([
                "alg" => "RS256",
                "typ" => "JWT"
            ])
        );


    $claim =
        base64UrlEncode(
            json_encode([
                "iss" =>
                    $clientEmail,

                "scope" =>
                    "https://www.googleapis.com/auth/firebase.messaging",

                "aud" =>
                    $tokenUri,

                "iat" =>
                    $now,

                "exp" =>
                    $now + 3600
            ])
        );


    $unsignedJwt =
        $header .
        "." .
        $claim;


    $privateKeyResource =
        openssl_pkey_get_private(
            $privateKey
        );


    if ($privateKeyResource === false) {

        throw new Exception(
            "Firebase private key invalid है।"
        );
    }


    $signature = "";


    $signed =
        openssl_sign(
            $unsignedJwt,
            $signature,
            $privateKeyResource,
            OPENSSL_ALGO_SHA256
        );


    if (!$signed) {

        throw new Exception(
            "Firebase JWT signature generate नहीं हुई।"
        );
    }


    $jwt =
        $unsignedJwt .
        "." .
        base64UrlEncode(
            $signature
        );


    $postData =
        http_build_query([
            "grant_type" =>
                "urn:ietf:params:oauth:grant-type:jwt-bearer",

            "assertion" =>
                $jwt
        ]);


    $ch =
        curl_init(
            $tokenUri
        );


    curl_setopt_array(
        $ch,
        [
            CURLOPT_POST =>
                true,

            CURLOPT_POSTFIELDS =>
                $postData,

            CURLOPT_RETURNTRANSFER =>
                true,

            CURLOPT_HTTPHEADER => [
                "Content-Type: application/x-www-form-urlencoded"
            ],

            CURLOPT_TIMEOUT =>
                30
        ]
    );


    $response =
        curl_exec($ch);


    if ($response === false) {

        $error =
            curl_error($ch);

        curl_close($ch);

        throw new Exception(
            "Google OAuth error: " .
            $error
        );
    }


    $httpCode =
        curl_getinfo(
            $ch,
            CURLINFO_HTTP_CODE
        );


    curl_close($ch);


    $result =
        json_decode(
            $response,
            true
        );


    if (
        $httpCode < 200 ||
        $httpCode >= 300 ||
        empty(
            $result["access_token"]
        )
    ) {

        throw new Exception(
            "Firebase OAuth failed. HTTP " .
            $httpCode .
            " : " .
            $response
        );
    }


    return $result["access_token"];
}


/* =========================================================
   SEND ONE FCM MESSAGE
   ========================================================= */

function sendFirebaseNotification(
    $accessToken,
    $projectId,
    $deviceToken,
    $title,
    $message,
    $icon,
    $link
) {

    $url =
        "https://fcm.googleapis.com/v1/projects/" .
        rawurlencode(
            $projectId
        ) .
        "/messages:send";


    $payload = [

        "message" => [

            "token" =>
                $deviceToken,


            "notification" => [

                "title" =>
                    $title,

                "body" =>
                    $message
            ],


            "android" => [

                "priority" =>
                    "HIGH",

                "notification" => [

                    "title" =>
                        $title,

                    "body" =>
                        $message,

                    "channel_id" =>
                        "pjmc_notifications"
                ]
            ],


            "data" => [

                "title" =>
                    $title,

                "message" =>
                    $message,

                "icon" =>
                    $icon,

                "link" =>
                    $link
            ]
        ]
    ];


    $ch =
        curl_init(
            $url
        );


    curl_setopt_array(
        $ch,
        [

            CURLOPT_POST =>
                true,

            CURLOPT_RETURNTRANSFER =>
                true,

            CURLOPT_POSTFIELDS =>
                json_encode(
                    $payload,
                    JSON_UNESCAPED_UNICODE
                ),

            CURLOPT_HTTPHEADER => [

                "Authorization: Bearer " .
                $accessToken,

                "Content-Type: application/json"
            ],

            CURLOPT_TIMEOUT =>
                30
        ]
    );


    $response =
        curl_exec($ch);


    if ($response === false) {

        $error =
            curl_error($ch);

        curl_close($ch);

        return [

            "success" =>
                false,

            "invalid_token" =>
                false,

            "error" =>
                $error
        ];
    }


    $httpCode =
        curl_getinfo(
            $ch,
            CURLINFO_HTTP_CODE
        );


    curl_close($ch);


    $result =
        json_decode(
            $response,
            true
        );


    if (
        $httpCode >= 200 &&
        $httpCode < 300
    ) {

        return [

            "success" =>
                true,

            "invalid_token" =>
                false,

            "response" =>
                $result
        ];
    }


    $lowerResponse =
        strtolower(
            $response
        );


    $invalidToken =
        strpos(
            $lowerResponse,
            "unregistered"
        ) !== false
        ||
        strpos(
            $lowerResponse,
            "invalid_argument"
        ) !== false;


    return [

        "success" =>
            false,

        "invalid_token" =>
            $invalidToken,

        "error" =>
            $response,

        "http_code" =>
            $httpCode
    ];
}


/* =========================================================
   STUDENT ID
   ========================================================= */

$studentId =
    isset($_GET['student_id'])
        ? (int)$_GET['student_id']
        : (int)($_POST['student_id'] ?? 0);


if ($studentId <= 0) {

    die("
        <div style='
            font-family:Arial;
            text-align:center;
            padding:50px;
        '>

            <h2>Student Select नहीं हुआ</h2>

            <a href='index.php'>
                Back
            </a>

        </div>
    ");
}


/* =========================================================
   LOAD STUDENT
   ========================================================= */

$stmt =
    $conn->prepare("
        SELECT *
        FROM students
        WHERE id = ?
        LIMIT 1
    ");

$stmt->execute([
    $studentId
]);


$student =
    $stmt->fetch(
        PDO::FETCH_ASSOC
    );


if (!$student) {

    die("Student Not Found");
}


/* =========================================================
   PHOTO
   ========================================================= */

$photo =
    "../assets/images/default-user.png";


if (!empty($student['photo'])) {

    $photoPath =
        "../../uploads/students/" .
        $student['photo'];


    if (
        file_exists($photoPath)
    ) {

        $photo =
            $photoPath;
    }
}


/* =========================================================
   CURRENT BALANCE + ADVANCE
   ========================================================= */

$balanceStmt =
    $conn->prepare("
        SELECT
            balance_after,
            advance_after

        FROM fees

        WHERE student_id = ?

        AND is_deleted = 0

        AND status = 'Active'

        ORDER BY id DESC

        LIMIT 1
    ");


$balanceStmt->execute([
    $studentId
]);


$lastBalance =
    $balanceStmt->fetch(
        PDO::FETCH_ASSOC
    );


$currentDue =
    0;


$currentAdvance =
    0;


if ($lastBalance) {

    $currentDue =
        max(
            0,
            (float)(
                $lastBalance[
                    'balance_after'
                ] ?? 0
            )
        );


    $currentAdvance =
        max(
            0,
            (float)(
                $lastBalance[
                    'advance_after'
                ] ?? 0
            )
        );
}


/* =========================================================
   ERROR
   ========================================================= */

$error = "";


/* =========================================================
   SAVE FEE
   ========================================================= */

if (
    $_SERVER['REQUEST_METHOD']
    === 'POST'
) {

    $studentId =
        (int)(
            $_POST['student_id']
            ?? 0
        );


    $amount =
        (float)(
            $_POST['amount']
            ?? 0
        );


    $discount =
        (float)(
            $_POST['discount']
            ?? 0
        );


    $entryDate =
        $_POST['entry_date']
        ??
        date('Y-m-d');


    $entryTime =
        $_POST['entry_time']
        ??
        date('H:i:s');


    $remarks =
        trim(
            $_POST['remarks']
            ?? ''
        );


    /* =====================================================
       VALIDATION
       ===================================================== */

    if ($studentId <= 0) {

        $error =
            "Student नहीं मिला।";

    }

    elseif ($amount <= 0) {

        $error =
            "Fee Amount ₹0 से अधिक होना चाहिए।";

    }

    elseif ($discount < 0) {

        $error =
            "Discount सही भरें।";

    }

    elseif ($discount > $amount) {

        $error =
            "Discount Fee Amount से अधिक नहीं हो सकता।";
    }


    /* =====================================================
       SAVE
       ===================================================== */

    if ($error === '') {

        try {

            $conn->beginTransaction();


            /* =================================================
               LATEST BALANCE
               ================================================= */

            $stmt =
                $conn->prepare("
                    SELECT
                        balance_after,
                        advance_after

                    FROM fees

                    WHERE student_id = ?

                    AND is_deleted = 0

                    AND status = 'Active'

                    ORDER BY id DESC

                    LIMIT 1

                    FOR UPDATE
                ");


            $stmt->execute([
                $studentId
            ]);


            $last =
                $stmt->fetch(
                    PDO::FETCH_ASSOC
                );


            $oldDue =
                0;


            $oldAdvance =
                0;


            if ($last) {

                $oldDue =
                    max(
                        0,
                        (float)(
                            $last[
                                'balance_after'
                            ] ?? 0
                        )
                    );


                $oldAdvance =
                    max(
                        0,
                        (float)(
                            $last[
                                'advance_after'
                            ] ?? 0
                        )
                    );
            }


            /* =================================================
               NET FEE
               ================================================= */

            $netFee =
                max(
                    0,
                    $amount -
                    $discount
                );


            /* =================================================
               ADVANCE ADJUSTMENT
               ================================================= */

            $advanceUsed =
                min(
                    $oldAdvance,
                    $netFee
                );


            /* =================================================
               NEW ADVANCE
               ================================================= */

            $newAdvance =
                max(
                    0,
                    $oldAdvance -
                    $advanceUsed
                );


            /* =================================================
               NEW DUE
               ================================================= */

            $newDue =
                max(
                    0,
                    $oldDue +
                    $netFee -
                    $advanceUsed
                );


            /* =================================================
               CREATED BY
               ================================================= */

            $createdBy =
                (int)(
                    $_SESSION['admin_id']
                );


            /* =================================================
               INSERT FEE
               ================================================= */

            $insert =
                $conn->prepare("
                    INSERT INTO fees
                    (
                        student_id,
                        transaction_type,
                        entry_date,
                        entry_time,
                        payment_date,
                        payment_time,
                        amount,
                        paid_amount,
                        discount,
                        balance_after,
                        advance_after,
                        payment_mode,
                        receipt_no,
                        remarks,
                        status,
                        is_deleted,
                        created_by
                    )

                    VALUES
                    (
                        ?,
                        'fee',
                        ?,
                        ?,
                        NULL,
                        NULL,
                        ?,
                        0,
                        ?,
                        ?,
                        ?,
                        NULL,
                        NULL,
                        ?,
                        'Active',
                        0,
                        ?
                    )
                ");


            $insert->execute([

                $studentId,

                $entryDate,

                $entryTime,

                $amount,

                $discount,

                $newDue,

                $newAdvance,

                $remarks,

                $createdBy

            ]);


            /* =================================================
               NOTIFICATION DATABASE RECORD
               ================================================= */

            $notificationTitle =
                "💰 फीस अपडेट";


            $notificationMessage =

                "आपकी फीस की जानकारी अपडेट की गई है।"
                . "\n\n"

                . "इस बार जोड़ा गया: ₹"
                . number_format(
                    $amount,
                    2
                )

                . "\n"

                . "डिस्काउंट: ₹"
                . number_format(
                    $discount,
                    2
                )

                . "\n"

                . "Advance Adjust: ₹"
                . number_format(
                    $advanceUsed,
                    2
                )

                . "\n\n"

                . "कुल बकाया: ₹"
                . number_format(
                    $newDue,
                    2
                );


            $notificationClass =
                !empty(
                    $student['class']
                )
                ?
                (string)$student['class']
                :
                null;


            $notification =
                $conn->prepare("
                    INSERT INTO notifications
                    (
                        student_id,
                        class,
                        title,
                        message,
                        type,
                        icon,
                        link,
                        is_read,
                        created_at
                    )

                    VALUES
                    (
                        ?,
                        ?,
                        ?,
                        ?,
                        'fees',
                        'fa-indian-rupee-sign',
                        'fees.php',
                        0,
                        NOW()
                    )
                ");


            $notification->execute([

                $studentId,

                $notificationClass,

                $notificationTitle,

                $notificationMessage

            ]);


            $conn->commit();


            /* =================================================
               SEND FCM ONLY TO THIS STUDENT
               ================================================= */

            $fcmSent =
                false;


            try {

                $tokenStmt =
                    $conn->prepare("
                        SELECT
                            id,
                            fcm_token

                        FROM students

                        WHERE id = ?

                        LIMIT 1
                    ");


                $tokenStmt->execute([
                    $studentId
                ]);


                $tokenStudent =
                    $tokenStmt->fetch(
                        PDO::FETCH_ASSOC
                    );


                $fcmToken =
                    trim(
                        (string)(
                            $tokenStudent[
                                'fcm_token'
                            ] ?? ''
                        )
                    );


                if ($fcmToken !== '') {

                    $accessToken =
                        getFirebaseAccessToken(
                            $firebaseClientEmail,
                            $firebasePrivateKey,
                            $firebaseTokenUri
                        );


                    $fcmResult =
                        sendFirebaseNotification(

                            $accessToken,

                            $firebaseProjectId,

                            $fcmToken,

                            $notificationTitle,

                            $notificationMessage,

                            'fa-indian-rupee-sign',

                            'fees.php'
                        );


                    if (
                        !empty(
                            $fcmResult['success']
                        )
                    ) {

                        $fcmSent =
                            true;

                    }

                    else {

                        if (
                            !empty(
                                $fcmResult[
                                    'invalid_token'
                                ]
                            )
                        ) {

                            $deleteToken =
                                $conn->prepare("
                                    UPDATE students

                                    SET fcm_token = NULL

                                    WHERE id = ?

                                    LIMIT 1
                                ");


                            $deleteToken->execute([
                                $studentId
                            ]);
                        }


                        error_log(
                            "Fee FCM failed for student ID " .
                            $studentId .
                            " : " .
                            (
                                $fcmResult[
                                    'error'
                                ]
                                ??
                                'Unknown FCM error'
                            )
                        );
                    }
                }

            }

            catch (Throwable $fcmError) {

                error_log(
                    "Fee FCM Exception student ID " .
                    $studentId .
                    " : " .
                    $fcmError->getMessage()
                );
            }


            /* =================================================
               SUCCESS MESSAGE
               ================================================= */

            $_SESSION['success'] =
                "Fee Successfully Added.";


            if ($fcmSent) {

                $_SESSION['success'] .=
                    " Student को App Notification भेज दिया गया।";

            }
            else {

                $_SESSION['success'] .=
                    " App Notification token उपलब्ध नहीं है या भेजा नहीं जा सका।";
            }


            /* =================================================
               SAME STUDENT LEDGER
               ================================================= */

            header(
                "Location: ledger.php?id="
                .
                $studentId
                .
                "&fee=success"
            );

            exit;


        }

        catch (Throwable $e) {

            if (
                $conn->inTransaction()
            ) {

                $conn->rollBack();
            }


            $error =
                "DATABASE ERROR: "
                .
                $e->getMessage();
        }
    }
}

?>


<!doctype html>

<html lang="hi">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="
        width=device-width,
        initial-scale=1,
        maximum-scale=1
    "
>

<title>
    Add Fee • PJMC
</title>


<link
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    rel="stylesheet"
>


<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
>


<style>

*{
    box-sizing:border-box;
}


body{

    margin:0;

    min-height:100vh;

    font-family:
        Arial,
        "Noto Sans Devanagari",
        sans-serif;

    background:

        radial-gradient(
            circle at 10% 0%,
            rgba(37,99,235,.12),
            transparent 30%
        ),

        radial-gradient(
            circle at 90% 0%,
            rgba(79,70,229,.12),
            transparent 30%
        ),

        #f3f6fb;

    color:#172033;
}


.page{

    width:100%;

    max-width:800px;

    margin:auto;

    padding:
        15px
        12px
        50px;
}


.header{

    display:flex;

    align-items:center;

    gap:12px;

    margin-bottom:15px;
}


.icon{

    width:50px;

    height:50px;

    flex:0 0 50px;

    display:grid;

    place-items:center;

    color:white;

    border-radius:16px;

    background:
        linear-gradient(
            145deg,
            #2563eb,
            #4338ca
        );

    box-shadow:
        0 10px 25px
        rgba(37,99,235,.25);
}


.header h2{

    margin:0;

    font-size:22px;

    font-weight:900;
}


.header small{

    color:#718096;

    font-size:11px;
}


.back{

    margin-left:auto;

    width:44px;

    height:44px;

    display:grid;

    place-items:center;

    color:#475569;

    text-decoration:none;

    border-radius:14px;

    background:#fff;

    border:
        1px solid #e1e8f0;

    box-shadow:
        0 7px 18px
        rgba(15,23,42,.08);
}


.main-card{

    background:#fff;

    border-radius:25px;

    padding:18px;

    box-shadow:
        0 20px 45px
        rgba(15,23,42,.09);
}


.section{

    padding:
        5px
        0
        20px;

    margin-bottom:20px;

    border-bottom:
        1px solid #e8edf3;
}


.section:last-child{

    border-bottom:0;

    margin-bottom:0;
}


.section-title{

    display:flex;

    align-items:center;

    gap:10px;

    margin-bottom:13px;

    font-size:17px;

    font-weight:900;
}


.section-title span{

    width:35px;

    height:35px;

    display:grid;

    place-items:center;

    color:#fff;

    border-radius:11px;

    background:
        linear-gradient(
            145deg,
            #2563eb,
            #4338ca
        );

    box-shadow:
        0 7px 15px
        rgba(37,99,235,.20);
}


.student{

    display:flex;

    align-items:center;

    gap:13px;

    padding:13px;

    border-radius:19px;

    background:
        linear-gradient(
            145deg,
            #f8fbff,
            #edf4ff
        );

    border:
        1px solid #dbe7fb;
}


.student img{

    width:62px;

    height:62px;

    flex:0 0 62px;

    object-fit:cover;

    border-radius:50%;

    border:3px solid #fff;

    box-shadow:
        0 6px 16px
        rgba(0,0,0,.15);
}


.student-name{

    font-size:17px;

    font-weight:900;
}


.student-info{

    margin-top:3px;

    color:#718096;

    font-size:11px;

    line-height:1.7;
}


.balance-grid{

    display:grid;

    grid-template-columns:
        1fr 1fr;

    gap:10px;

    margin-top:12px;
}


.balance-box{

    padding:14px;

    text-align:center;

    border-radius:16px;

    background:#f8fafc;

    border:
        1px solid #e3eaf1;
}


.balance-box small{

    display:block;

    color:#7b8794;

    font-size:10px;
}


.balance-box strong{

    display:block;

    margin-top:4px;

    font-size:19px;
}


.due-value{

    color:#dc2626;
}


.advance-value{

    color:#2563eb;
}


.fee-box{

    padding:16px;

    border-radius:20px;

    background:
        linear-gradient(
            145deg,
            #f8fbff,
            #eef4ff
        );

    border:
        1px solid #dce8fa;
}


label{

    display:block;

    margin-bottom:6px;

    color:#475569;

    font-size:13px;

    font-weight:800;
}


.form-control{

    min-height:50px;

    border-radius:15px;

    border:
        1px solid #dce5ef;

    font-size:16px;
}


.form-control:focus{

    border-color:#647cff;

    box-shadow:
        0 0 0 4px
        rgba(37,99,235,.10);
}


.summary{

    display:grid;

    grid-template-columns:
        repeat(3,1fr);

    gap:8px;

    margin-top:12px;
}


.summary-box{

    padding:11px 5px;

    text-align:center;

    border-radius:14px;

    background:#fff;

    border:
        1px solid #e4eaf1;
}


.summary-box small{

    display:block;

    color:#7b8794;

    font-size:9px;
}


.summary-box strong{

    display:block;

    margin-top:3px;

    font-size:14px;
}


.fee-value{

    color:#2563eb;
}


.discount-value{

    color:#d97706;
}


.adjust-value{

    color:#2563eb;
}


.due-value-live{

    color:#dc2626;
}


.info{

    margin-top:11px;

    padding:11px 13px;

    color:#64748b;

    background:#f8fafc;

    border-radius:13px;

    font-size:11px;

    line-height:1.7;
}


.error{

    margin-bottom:14px;

    padding:13px;

    color:#991b1b;

    background:#fff1f2;

    border:
        1px solid #fecdd3;

    border-radius:15px;

    font-size:12px;

    word-break:break-word;
}


.save{

    width:100%;

    min-height:57px;

    border:0;

    border-radius:17px;

    color:#fff;

    font-size:17px;

    font-weight:900;

    background:
        linear-gradient(
            145deg,
            #2563eb,
            #4338ca
        );

    box-shadow:
        0 12px 25px
        rgba(37,99,235,.25);

    transition:.2s;
}


.save:hover{

    transform:
        translateY(-2px);
}


.save:active{

    transform:
        translateY(2px);
}


.save:disabled{

    opacity:.7;

    transform:none;
}


@media(max-width:600px){

    .page{

        padding:
            10px
            8px
            35px;
    }


    .main-card{

        padding:13px;

        border-radius:21px;
    }


    .header h2{

        font-size:20px;
    }


    .icon{

        width:45px;

        height:45px;

        flex-basis:45px;
    }


    .student{

        padding:11px;

        border-radius:17px;
    }


    .student img{

        width:55px;

        height:55px;

        flex-basis:55px;
    }


    .student-name{

        font-size:15px;
    }


    .student-info{

        font-size:10px;
    }


    .balance-box strong{

        font-size:17px;
    }


    .summary-box strong{

        font-size:12px;
    }

}

</style>

</head>


<body>


<div class="page">


<div class="header">


<div class="icon">

<i
    class="fa-solid
    fa-file-circle-plus">
</i>

</div>


<div>

<h2>
    Add Fee
</h2>

<small>
    इसी Student के Ledger में Fee जोड़ें
</small>

</div>


<a
    href="ledger.php?id=<?php
        echo $studentId;
    ?>"
    class="back"
>

<i
    class="fa-solid
    fa-arrow-left">
</i>

</a>


</div>


<?php if ($error): ?>

<div class="error">

<i
    class="fa-solid
    fa-circle-exclamation
    me-2">
</i>

<?php echo h($error); ?>

</div>

<?php endif; ?>


<div class="main-card">


<form
    method="post"
    id="feeForm"
>


<input
    type="hidden"
    name="student_id"
    value="<?php
        echo $studentId;
    ?>"
>


<div class="section">


<div class="section-title">

<span>

<i
    class="fa-solid
    fa-user-check">
</i>

</span>

Selected Student

</div>


<div class="student">


<img
    src="<?php
        echo h($photo);
    ?>"
    alt="Student"
>


<div>


<div class="student-name">

<?php

echo h(
    $student[
        'student_name'
    ]
);

?>

</div>


<div class="student-info">

<?php

if (
    !empty(
        $student[
            'father_name'
        ]
    )
) {

    echo
        'Father: '
        .
        h(
            $student[
                'father_name'
            ]
        );
}


if (
    !empty(
        $student['class']
    )
) {

    echo
        ' • Class '
        .
        h(
            $student['class']
        );
}


if (
    !empty(
        $student['roll_no']
    )
) {

    echo
        ' • Roll '
        .
        h(
            $student['roll_no']
        );
}

?>

<br>

<?php

if (
    !empty(
        $student[
            'admission_no'
        ]
    )
) {

    echo
        'Admission: '
        .
        h(
            $student[
                'admission_no'
            ]
        );
}

?>

</div>


</div>


</div>


</div>


<div class="section">


<div class="section-title">

<span>

<i
    class="fa-solid
    fa-wallet">
</i>

</span>

Current Balance

</div>


<div class="balance-grid">


<div class="balance-box">

<small>
    Current Due
</small>

<strong
    class="due-value"
>

₹<?php

echo number_format(
    $currentDue,
    2
);

?>

</strong>

</div>


<div class="balance-box">

<small>
    Advance
</small>

<strong
    class="advance-value"
>

₹<?php

echo number_format(
    $currentAdvance,
    2
);

?>

</strong>

</div>


</div>


</div>


<div class="section">


<div class="section-title">

<span>

<i
    class="fa-solid
    fa-indian-rupee-sign">
</i>

</span>

Fee Details

</div>


<div class="fee-box">


<div class="row g-3">


<div class="col-12">

<label>
    Fee Amount *
</label>


<input
    type="number"
    name="amount"
    id="amount"
    class="form-control"
    min="0"
    step="0.01"
    inputmode="decimal"
    placeholder="₹ 0.00"
    value="<?php

        echo h(
            $_POST[
                'amount'
            ]
            ?? ''
        );

    ?>"
    required
>

</div>


<div class="col-12">

<label>
    Discount
</label>


<input
    type="number"
    name="discount"
    id="discount"
    class="form-control"
    min="0"
    step="0.01"
    inputmode="decimal"
    placeholder="₹ 0.00"
    value="<?php

        echo h(
            $_POST[
                'discount'
            ]
            ?? '0'
        );

    ?>"
>

</div>


</div>


<div class="summary">


<div class="summary-box">

<small>
    Fee
</small>

<strong
    id="feeResult"
    class="fee-value"
>

₹0.00

</strong>

</div>


<div class="summary-box">

<small>
    Discount
</small>

<strong
    id="discountResult"
    class="discount-value"
>

₹0.00

</strong>

</div>


<div class="summary-box">

<small>
    Advance Adjust
</small>

<strong
    id="advanceResult"
    class="adjust-value"
>

₹0.00

</strong>

</div>


<div
    class="summary-box"
    style="grid-column:1/-1;"
>

<small>
    New Balance / Due
</small>

<strong
    id="dueResult"
    class="due-value-live"
>

₹<?php

echo number_format(
    $currentDue,
    2
);

?>

</strong>

</div>


</div>


<div class="info">

<i
    class="fa-solid
    fa-circle-info
    me-1">
</i>

अगर Student के पास Advance है,
तो वह नई Fee में automatically
adjust होगा।
इस स्क्रीन पर
<b>Payment नहीं लिया जाएगा</b>।

<br>

Fee save होने के बाद
<b>इसी Student के App पर notification</b>
भेजा जाएगा।

</div>


</div>


</div>


<div class="section">


<div class="section-title">

<span>

<i
    class="fa-solid
    fa-calendar-days">
</i>

</span>

Entry Date & Time

</div>


<div class="row g-3">


<div class="col-12 col-md-6">

<label>
    Entry Date
</label>


<input
    type="date"
    name="entry_date"
    class="form-control"
    value="<?php

        echo h(
            $_POST[
                'entry_date'
            ]
            ??
            date('Y-m-d')
        );

    ?>"
    required
>

</div>


<div class="col-12 col-md-6">

<label>
    Entry Time
</label>


<input
    type="time"
    name="entry_time"
    class="form-control"
    value="<?php

        echo h(
            $_POST[
                'entry_time'
            ]
            ??
            date('H:i')
        );

    ?>"
    required
>

</div>


</div>


</div>


<div class="section">


<div class="section-title">

<span>

<i
    class="fa-regular
    fa-note-sticky">
</i>

</span>

Remarks

</div>


<textarea
    name="remarks"
    class="form-control"
    rows="3"
    placeholder="कोई जरूरी जानकारी..."
><?php

echo h(
    $_POST[
        'remarks'
    ]
    ?? ''
);

?></textarea>


</div>


<div class="section">


<button
    type="submit"
    class="save"
    id="saveBtn"
>

<i
    class="fa-solid
    fa-plus-circle
    me-2">
</i>

Add Fee

</button>


</div>


</form>


</div>


</div>


<script>

const currentDue =
    <?php

    echo json_encode(
        $currentDue
    );

    ?>;


const currentAdvance =
    <?php

    echo json_encode(
        $currentAdvance
    );

    ?>;


function calculateFee(){

    const amount =
        parseFloat(
            document.getElementById(
                "amount"
            ).value
        ) || 0;


    const discount =
        parseFloat(
            document.getElementById(
                "discount"
            ).value
        ) || 0;


    const safeDiscount =
        Math.min(
            discount,
            amount
        );


    const netFee =
        Math.max(
            0,
            amount -
            safeDiscount
        );


    const advanceUsed =
        Math.min(
            currentAdvance,
            netFee
        );


    const newDue =
        Math.max(
            0,
            currentDue +
            netFee -
            advanceUsed
        );


    document.getElementById(
        "feeResult"
    ).textContent =
        "₹" +
        amount.toLocaleString(
            "en-IN",
            {
                minimumFractionDigits:2,
                maximumFractionDigits:2
            }
        );


    document.getElementById(
        "discountResult"
    ).textContent =
        "₹" +
        safeDiscount.toLocaleString(
            "en-IN",
            {
                minimumFractionDigits:2,
                maximumFractionDigits:2
            }
        );


    document.getElementById(
        "advanceResult"
    ).textContent =
        "₹" +
        advanceUsed.toLocaleString(
            "en-IN",
            {
                minimumFractionDigits:2,
                maximumFractionDigits:2
            }
        );


    document.getElementById(
        "dueResult"
    ).textContent =
        "₹" +
        newDue.toLocaleString(
            "en-IN",
            {
                minimumFractionDigits:2,
                maximumFractionDigits:2
            }
        );
}


document
    .getElementById(
        "amount"
    )
    .addEventListener(
        "input",
        calculateFee
    );


document
    .getElementById(
        "discount"
    )
    .addEventListener(
        "input",
        calculateFee
    );


calculateFee();


document
    .getElementById(
        "feeForm"
    )
    .addEventListener(
        "submit",
        function(e){

            const amount =
                parseFloat(
                    document.getElementById(
                        "amount"
                    ).value
                ) || 0;


            if (amount <= 0) {

                e.preventDefault();

                alert(
                    "कृपया Fee Amount भरें।"
                );

                return;
            }


            const button =
                document.getElementById(
                    "saveBtn"
                );


            button.disabled = true;


            button.innerHTML =
                '<i class="fa-solid fa-spinner fa-spin me-2"></i>' +
                ' Saving...';

        }
    );

</script>


</body>

</html>