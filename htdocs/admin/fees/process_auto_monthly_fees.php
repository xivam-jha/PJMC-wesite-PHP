<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

date_default_timezone_set('Asia/Kolkata');

require_once("../../config.php");

/* =========================================================
   🔥 FIREBASE FCM CONFIGURATION
   =========================================================

   यहाँ अपनी Firebase Service Account की details डालें।

   केवल इन 3 जगहों पर अपनी असली value डालनी है:
   1. project_id
   2. client_email
   3. private_key

   ⚠️ Private Key को किसी को chat में भेजने की जरूरत नहीं।
========================================================= */

$firebaseServiceAccount = [

    'project_id' =>
        'pjmc-student',

    'client_email' =>
        'firebase-adminsdk-fbsvc@pjmc-student.iam.gserviceaccount.com',

    'private_key' =>
        '-----BEGIN PRIVATE KEY-----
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
',

    /* इसे सामान्यतः बदलने की जरूरत नहीं */
    'token_uri' =>
        'https://oauth2.googleapis.com/token'

];

$firebaseAccessTokenCache = null;
$firebaseProjectIdCache = null;


/* =========================================================
   FCM HELPER FUNCTIONS
========================================================= */

function autoFeeBase64UrlEncode($data)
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


function autoFeeGetFirebaseAccessToken($service)
{
    if (
        !is_array($service)
        ||
        empty($service['client_email'])
        ||
        empty($service['private_key'])
        ||
        empty($service['token_uri'])
        ||
        empty($service['project_id'])
    ) {

        throw new Exception(
            "Firebase configuration incomplete है।"
        );

    }


    global $firebaseProjectIdCache;

    $firebaseProjectIdCache =
        $service['project_id'];


    $now = time();


    $header =
        autoFeeBase64UrlEncode(
            json_encode([
                'alg' => 'RS256',
                'typ' => 'JWT'
            ])
        );


    $claim =
        autoFeeBase64UrlEncode(
            json_encode([
                'iss' =>
                    $service['client_email'],

                'scope' =>
                    'https://www.googleapis.com/auth/firebase.messaging',

                'aud' =>
                    $service['token_uri'],

                'iat' =>
                    $now,

                'exp' =>
                    $now + 3600
            ])
        );


    $unsignedJwt =
        $header
        .
        '.'
        .
        $claim;


    $privateKey =
        openssl_pkey_get_private(
            $service['private_key']
        );


    if ($privateKey === false) {

        throw new Exception(
            "Firebase private key load नहीं हुई।"
        );

    }


    $signature = '';


    if (
        !openssl_sign(
            $unsignedJwt,
            $signature,
            $privateKey,
            OPENSSL_ALGO_SHA256
        )
    ) {

        throw new Exception(
            "Firebase JWT signature generate नहीं हुई।"
        );

    }


    $jwt =
        $unsignedJwt
        .
        '.'
        .
        autoFeeBase64UrlEncode(
            $signature
        );


    $postFields =
        http_build_query([

            'grant_type' =>
                'urn:ietf:params:oauth:grant-type:jwt-bearer',

            'assertion' =>
                $jwt

        ]);


    $ch =
        curl_init(
            $service['token_uri']
        );


    curl_setopt_array($ch, [

        CURLOPT_POST =>
            true,

        CURLOPT_POSTFIELDS =>
            $postFields,

        CURLOPT_RETURNTRANSFER =>
            true,

        CURLOPT_HTTPHEADER => [

            'Content-Type: application/x-www-form-urlencoded',
            'Accept: application/json'

        ],

        CURLOPT_TIMEOUT =>
            30,

        CURLOPT_SSL_VERIFYPEER =>
            true,

        CURLOPT_SSL_VERIFYHOST =>
            2

    ]);


    $response =
        curl_exec($ch);


    if (
        $response === false
    ) {

        $error =
            curl_error($ch);

        curl_close($ch);

        throw new Exception(
            "Google OAuth request failed: "
            .
            $error
        );

    }


    $httpCode =
        curl_getinfo(
            $ch,
            CURLINFO_HTTP_CODE
        );


    curl_close($ch);


    $data =
        json_decode(
            $response,
            true
        );


    if (
        $httpCode < 200
        ||
        $httpCode >= 300
        ||
        empty(
            $data['access_token']
        )
    ) {

        throw new Exception(

            "Google OAuth error HTTP "
            .
            $httpCode
            .
            ": "
            .
            $response

        );

    }


    return $data['access_token'];
}


function autoFeeSendFcmNotification(
    $accessToken,
    $projectId,
    $deviceToken,
    $title,
    $message,
    $link = ''
) {

    $url =
        "https://fcm.googleapis.com/v1/projects/"
        .
        rawurlencode($projectId)
        .
        "/messages:send";


    $payload = [

        'message' => [

            'token' =>
                $deviceToken,

            'notification' => [

                'title' =>
                    $title,

                'body' =>
                    $message

            ],

            'android' => [

                'priority' =>
                    'HIGH',

                'notification' => [

                    'title' =>
                        $title,

                    'body' =>
                        $message,

                    'channel_id' =>
                        'pjmc_notifications'

                ]

            ],

            'data' => [

                'title' =>
                    $title,

                'message' =>
                    $message,

                'link' =>
                    $link

            ]

        ]

    ];


    $ch =
        curl_init($url);


    curl_setopt_array($ch, [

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

            'Authorization: Bearer '
            .
            $accessToken,

            'Content-Type: application/json; charset=UTF-8'

        ],

        CURLOPT_TIMEOUT =>
            30,

        CURLOPT_SSL_VERIFYPEER =>
            true,

        CURLOPT_SSL_VERIFYHOST =>
            2

    ]);


    $response =
        curl_exec($ch);


    if (
        $response === false
    ) {

        $error =
            curl_error($ch);

        curl_close($ch);

        return [

            'success' =>
                false,

            'invalid_token' =>
                false,

            'error' =>
                $error

        ];

    }


    $httpCode =
        curl_getinfo(
            $ch,
            CURLINFO_HTTP_CODE
        );


    curl_close($ch);


    $data =
        json_decode(
            $response,
            true
        );


    if (
        $httpCode >= 200
        &&
        $httpCode < 300
    ) {

        return [

            'success' =>
                true,

            'invalid_token' =>
                false,

            'response' =>
                $data

        ];

    }


    $errorText =
        strtolower($response);


    $invalidToken =

        strpos(
            $errorText,
            'unregistered'
        ) !== false

        ||

        strpos(
            $errorText,
            'invalid_argument'
        ) !== false;


    return [

        'success' =>
            false,

        'invalid_token' =>
            $invalidToken,

        'error' =>
            $response,

        'http_code' =>
            $httpCode

    ];

}



/* =========================================================
   CURRENT DATE / TIME
========================================================= */

$timezone = new DateTimeZone('Asia/Kolkata');

$now = new DateTime('now', $timezone);

$currentDate  = $now->format('Y-m-d');
$currentTime  = $now->format('H:i:s');
$currentMonth = $now->format('Y-m');


/* =========================================================
   RESULT COUNTERS
========================================================= */

$checked = 0;
$added   = 0;
$skipped = 0;
$errors  = 0;

$results = [];

/* FCM diagnostics */
$fcmDiagnostics = [];


/* =========================================================
   HELPER
   किसी महीने की scheduled date निकालना
========================================================= */

function getScheduledDate(
    $year,
    $month,
    $day
) {

    $daysInMonth = cal_days_in_month(
        CAL_GREGORIAN,
        $month,
        $year
    );

    /*
     * अगर 31 तारीख सेट है और उस महीने में
     * 31 नहीं है तो महीने की आखिरी तारीख होगी।
     */

    $actualDay = min(
        (int)$day,
        $daysInMonth
    );

    return sprintf(
        '%04d-%02d-%02d',
        $year,
        $month,
        $actualDay
    );
}


/* =========================================================
   MONTH +1
========================================================= */

function nextMonth(
    $year,
    $month
) {

    $month++;

    if ($month > 12) {

        $month = 1;

        $year++;

    }

    return [
        $year,
        $month
    ];
}


/* =========================================================
   GET ACTIVE AUTO FEES
========================================================= */

try {

    $stmt = $conn->prepare("

        SELECT

            amf.*,

            s.student_name,

            s.class,

            s.admission_no,

            s.mobile,

            s.fcm_token

        FROM auto_monthly_fees amf

        LEFT JOIN students s

            ON s.id = amf.student_id

        WHERE amf.status = 'Active'

        ORDER BY amf.id ASC

    ");

    $stmt->execute();

    $autoFees = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

}
catch (Throwable $e) {

    die("

        <div style='
            font-family:Arial;
            max-width:800px;
            margin:50px auto;
            padding:25px;
            background:#f8d7da;
            color:#842029;
            border-radius:15px;
        '>

            <h2>❌ Database Error</h2>

            <p>
                "
                .
                htmlspecialchars(
                    $e->getMessage()
                )
                .
                "
            </p>

        </div>

    ");

}


/* =========================================================
   PROCESS EACH AUTO FEE SETTING
========================================================= */

foreach ($autoFees as $auto) {

    $checked++;


    $autoId =
        (int)$auto['id'];

    $studentId =
        (int)$auto['student_id'];

    $amount =
        (float)$auto['amount'];

    $dayOfMonth =
        (int)$auto['day_of_month'];

    $runTime =
        $auto['run_time'];

    $lastRunMonth =
        $auto['last_run_month']
        ??
        null;

    $studentName =
        $auto['student_name']
        ??
        'Student';

    $studentClass =
        $auto['class']
        ??
        '';


    /* =====================================================
       VALIDATION
    ===================================================== */

    if (

        $studentId <= 0

        ||

        $amount <= 0

        ||

        $dayOfMonth < 1

        ||

        $dayOfMonth > 31

    ) {

        $skipped++;

        $results[] = [

            'type' => 'skip',

            'student' =>
                $studentName,

            'message' =>
                'Invalid Auto Fee setting.'

        ];

        continue;

    }


    /* =====================================================
       LOCK AUTO FEE
    ===================================================== */

    try {

        $conn->beginTransaction();


        $lock = $conn->prepare("

            SELECT *

            FROM auto_monthly_fees

            WHERE id = ?

            LIMIT 1

            FOR UPDATE

        ");

        $lock->execute([
            $autoId
        ]);


        $lockedAuto =
            $lock->fetch(
                PDO::FETCH_ASSOC
            );


        if (!$lockedAuto) {

            throw new Exception(
                "Auto Fee setting not found."
            );

        }


        if (
            $lockedAuto['status']
            !==
            'Active'
        ) {

            $conn->rollBack();

            $skipped++;

            continue;

        }


        /*
         * Latest values database से।
         */

        $amount =
            (float)$lockedAuto['amount'];

        $dayOfMonth =
            (int)$lockedAuto['day_of_month'];

        $runTime =
            $lockedAuto['run_time'];

        $lastRunMonth =
            $lockedAuto['last_run_month']
            ??
            null;


        /* =================================================
           DETERMINE FIRST MONTH TO PROCESS
        ================================================= */

        if (
            empty($lastRunMonth)
        ) {

            /*
             * पहली बार चल रहा है।
             *
             * जिस तारीख को automation बनाई गई है,
             * उसके पहले की scheduled date को process नहीं करेंगे।
             *
             * उदाहरण:
             * Automation created: 31 Aug
             * Monthly day: 15
             * => 15 Aug skip, 15 Sep first run
             */

            $createdAtRaw =
                trim(
                    (string)($lockedAuto['created_at'] ?? '')
                );

            $createdAt =
                null;

            if ($createdAtRaw !== '') {

                try {

                    $createdAt =
                        new DateTime(
                            $createdAtRaw,
                            $timezone
                        );

                } catch (Throwable $createdAtError) {

                    $createdAt = null;

                }

            }

            /*
             * Default fallback:
             * अगर created_at unavailable है,
             * तो current month से ही शुरू करें।
             */

            if ($createdAt === null) {

                $startYear =
                    (int)$now->format('Y');

                $startMonth =
                    (int)$now->format('m');

            }
            else {

                /*
                 * Created month/year से शुरुआत।
                 */

                $createdYear =
                    (int)$createdAt->format('Y');

                $createdMonth =
                    (int)$createdAt->format('m');

                $createdDay =
                    (int)$createdAt->format('d');

                $scheduledDateInCreatedMonth =
                    getScheduledDate(
                        $createdYear,
                        $createdMonth,
                        $dayOfMonth
                    );

                /*
                 * अगर automation बनने के समय
                 * उस महीने की scheduled date निकल चुकी थी,
                 * तो पहला run अगले महीने होगा।
                 *
                 * उदाहरण:
                 * created = 31 Aug
                 * day = 15
                 * 15 Aug < 31 Aug
                 * => September
                 */

                if (
                    $scheduledDateInCreatedMonth
                    <
                    $createdAt->format('Y-m-d')
                ) {

                    [
                        $startYear,
                        $startMonth
                    ] =
                        nextMonth(
                            $createdYear,
                            $createdMonth
                        );

                }
                else {

                    /*
                     * Scheduled date अभी बाकी है
                     * या creation day पर ही है।
                     */

                    $startYear =
                        $createdYear;

                    $startMonth =
                        $createdMonth;

                }

            }

        }
        else {

            /*
             * last_run_month के अगले महीने से शुरू।
             */

            $parts =
                explode(
                    '-',
                    $lastRunMonth
                );


            if (
                count($parts) !== 2
            ) {

                $startYear =
                    (int)$now->format('Y');

                $startMonth =
                    (int)$now->format('m');

            }
            else {

                $startYear =
                    (int)$parts[0];

                $startMonth =
                    (int)$parts[1];


                [
                    $startYear,
                    $startMonth
                ] =
                nextMonth(
                    $startYear,
                    $startMonth
                );

            }

        }


        /* =================================================
           CURRENT YEAR / MONTH
        ================================================= */

        $targetYear =
            (int)$now->format('Y');

        $targetMonth =
            (int)$now->format('m');


        /* =================================================
           CHECK START IS NOT FUTURE
        ================================================= */

        if (

            $startYear > $targetYear

            ||

            (
                $startYear === $targetYear

                &&

                $startMonth > $targetMonth
            )

        ) {

            $conn->commit();

            $skipped++;

            $results[] = [

                'type' => 'skip',

                'student' =>
                    $studentName,

                'message' =>
                    'No fee is due yet.'

            ];

            continue;

        }


        /* =================================================
           GET LATEST BALANCE
        ================================================= */

        $balanceStmt = $conn->prepare("

            SELECT

                balance_after,

                advance_after

            FROM fees

            WHERE

                student_id = ?

            AND

                is_deleted = 0

            AND

                status = 'Active'

            ORDER BY id DESC

            LIMIT 1

            FOR UPDATE

        ");


        $balanceStmt->execute([

            $studentId

        ]);


        $lastBalance =
            $balanceStmt->fetch(
                PDO::FETCH_ASSOC
            );


        $oldDue = 0;

        $oldAdvance = 0;


        if ($lastBalance) {

            $oldDue = max(

                0,

                (float)(
                    $lastBalance[
                        'balance_after'
                    ]
                    ??
                    0
                )

            );


            $oldAdvance = max(

                0,

                (float)(
                    $lastBalance[
                        'advance_after'
                    ]
                    ??
                    0
                )

            );

        }


        /* =================================================
           PROCESS MISSED MONTHS ONE BY ONE
        ================================================= */

        $loopYear =
            $startYear;

        $loopMonth =
            $startMonth;


        $studentAddedCount = 0;


        while (true) {


            /* =============================================
               SCHEDULED DATE
            ============================================= */

            $scheduledDate =
                getScheduledDate(

                    $loopYear,

                    $loopMonth,

                    $dayOfMonth

                );


            /* =============================================
               CURRENT MONTH TIME CHECK
               
               Future scheduled time होने पर अभी नहीं।
            ============================================= */

            if (

                $loopYear === $targetYear

                &&

                $loopMonth === $targetMonth

            ) {

                if (
                    $currentDate
                    <
                    $scheduledDate
                ) {

                    break;

                }


                if (

                    $currentDate
                    ===
                    $scheduledDate

                    &&

                    $currentTime
                    <
                    $runTime

                ) {

                    break;

                }

            }


            /* =============================================
               ADVANCE ADJUSTMENT
            ============================================= */

            $advanceUsed = min(

                $oldAdvance,

                $amount

            );


            $newAdvance = max(

                0,

                $oldAdvance
                -
                $advanceUsed

            );


            /* =============================================
               NEW DUE
            ============================================= */

            $newDue = max(

                0,

                $oldDue
                +
                $amount
                -
                $advanceUsed

            );


            /* =============================================
               REMARK
            ============================================= */

            /* =============================================
               FEE MONTH NAME
               Example:
               Automatic Monthly Fee - August 2026
            ============================================= */

            $feeMonth = date(

                'F Y',

                strtotime(

                    sprintf(

                        '%04d-%02d-01',

                        $loopYear,

                        $loopMonth

                    )

                )

            );


            $remarks =

                "Automatic Monthly Fee - "
                .
                $feeMonth;


            /* =============================================
               ENTRY TIME
               
               Scheduled date की date रखेंगे।
               Time scheduled time रहेगा।
            ============================================= */

            $entryTime =
                $runTime;


            /*
             * अगर scheduled time invalid somehow हो,
             * current time fallback।
             */

            if (
                empty($entryTime)
            ) {

                $entryTime =
                    '00:00:00';

            }


            /* =============================================
               INSERT FEE
            ============================================= */

            $insert = $conn->prepare("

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

                    0,

                    ?,

                    ?,

                    NULL,

                    NULL,

                    ?,

                    'Active',

                    0,

                    NULL

                )

            ");


            $insert->execute([

                $studentId,

                $scheduledDate,

                $entryTime,

                $amount,

                $newDue,

                $newAdvance,

                $remarks

            ]);


            /* =============================================
               NOTIFICATION
               
               हर missed month की अलग notification।
            ============================================= */

            try {

                $formattedDate =
                    date(
                        'd M Y',
                        strtotime(
                            $scheduledDate
                        )
                    );


                $notificationTitle =
                    "💰 मासिक फीस अपडेट";


                $notificationMessage =

                    "आपके खाते में "
                    .
                    $formattedDate
                    .
                    " की मासिक फीस "
                    .
                    "अपने-आप जोड़ दी गई है।"

                    .

                    "\n\n"

                    .

                    "जुड़ी हुई फीस: ₹"
                    .
                    number_format(
                        $amount,
                        2
                    )

                    .

                    "\n"

                    .

                    "Fee Date: "
                    .
                    $formattedDate

                    .

                    "\n"

                    .

                    "Advance से समायोजन: ₹"
                    .
                    number_format(
                        $advanceUsed,
                        2
                    )

                    .

                    "\n"

                    .

                    "कुल बकाया: ₹"
                    .
                    number_format(
                        $newDue,
                        2
                    );


                $notification =
                    $conn->prepare("

                        INSERT INTO notifications

                        (

                            student_id,

                            class,

                            title,

                            message,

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

                            ?,

                            ?,

                            0,

                            ?

                        )

                    ");


                /*
                 * Notification की created_at भी
                 * scheduled fee date/time रख रहे हैं।
                 */

                $notificationCreatedAt =
                    $scheduledDate
                    .
                    ' '
                    .
                    $entryTime;


                $notification->execute([

                    $studentId,

                    (
                        $studentClass !== ''
                        ?
                        (string)$studentClass
                        :
                        null
                    ),

                    $notificationTitle,

                    $notificationMessage,

                    'fa-indian-rupee-sign',

                    'fees.php',

                    $notificationCreatedAt

                ]);

            }

            catch (Throwable $notificationError) {

                /*
                 * Notification fail होने पर
                 * Fee entry फिर भी बनी रहेगी।
                 */

                error_log(

                    "Auto Fee Notification Error: "
                    .
                    $notificationError->getMessage()

                );

            }




            /* =====================================================
               📱 ANDROID APP PUSH NOTIFICATION (FCM)
               INDEPENDENT OF DASHBOARD NOTIFICATION
               ===================================================== */

            try {

                $fcmToken = trim(
                    (string)(
                        $auto['fcm_token'] ?? ''
                    )
                );

                $fcmInfo = [
                    'student_id' => $studentId,
                    'student' => $studentName,
                    'token' => $fcmToken !== '' ? 'YES' : 'NO',
                    'status' => 'NOT_SENT',
                    'http_code' => '',
                    'response' => ''
                ];

                if ($fcmToken !== '') {

                    if (empty($firebaseProjectIdCache)) {
                        $firebaseProjectIdCache =
                            $firebaseServiceAccount['project_id'];
                    }

                    if (empty($firebaseAccessTokenCache)) {
                        $firebaseAccessTokenCache =
                            autoFeeGetFirebaseAccessToken(
                                $firebaseServiceAccount
                            );
                    }

                    $pushResult =
                        autoFeeSendFcmNotification(
                            $firebaseAccessTokenCache,
                            $firebaseProjectIdCache,
                            $fcmToken,
                            $notificationTitle,
                            $notificationMessage,
                            'notifications.php'
                        );

                    if (!empty($pushResult['success'])) {

                        $fcmInfo['status'] = 'SENT';
                        $fcmInfo['http_code'] =
                            $pushResult['http_code'] ?? 200;
                        $fcmInfo['response'] =
                            json_encode(
                                $pushResult['response'] ?? [],
                                JSON_UNESCAPED_UNICODE
                            );

                    } else {

                        $fcmInfo['status'] = 'FAILED';
                        $fcmInfo['http_code'] =
                            $pushResult['http_code'] ?? 0;
                        $fcmInfo['response'] =
                            $pushResult['error'] ?? 'Unknown FCM error';

                        if (!empty($pushResult['invalid_token'])) {

                            $clearToken = $conn->prepare("
                                UPDATE students
                                SET fcm_token = NULL
                                WHERE id = ?
                                LIMIT 1
                            ");

                            $clearToken->execute([
                                $studentId
                            ]);
                        }
                    }

                } else {

                    $fcmInfo['status'] = 'SKIPPED';
                    $fcmInfo['response'] =
                        'No FCM token found in students.fcm_token.';
                }

                $fcmDiagnostics[] = $fcmInfo;

            }
            catch (Throwable $fcmError) {

                $fcmDiagnostics[] = [
                    'student_id' => $studentId,
                    'student' => $studentName,
                    'token' => !empty($fcmToken) ? 'YES' : 'NO',
                    'status' => 'ERROR',
                    'http_code' => 0,
                    'response' => $fcmError->getMessage()
                ];

                error_log(
                    'Auto Fee independent FCM Error for student ' .
                    $studentId .
                    ': ' .
                    $fcmError->getMessage()
                );
            }
            /* =============================================
               UPDATE BALANCE FOR NEXT MONTH
            ============================================= */

            $oldDue =
                $newDue;

            $oldAdvance =
                $newAdvance;


            $studentAddedCount++;


            /* =============================================
               IF CURRENT MONTH COMPLETED
            ============================================= */

            if (

                $loopYear === $targetYear

                &&

                $loopMonth === $targetMonth

            ) {

                break;

            }


            /* =============================================
               NEXT MONTH
            ============================================= */

            [
                $loopYear,
                $loopMonth
            ] = nextMonth(

                $loopYear,

                $loopMonth

            );


            /*
             * Safety:
             * किसी कारण से बहुत दूर जाने से रोकें।
             */

            if ($studentAddedCount > 120) {

                throw new Exception(
                    "Too many missed months."
                );

            }

        }


        /* =================================================
           UPDATE AUTO FEE LAST RUN
        ================================================= */

        if (
            $studentAddedCount > 0
        ) {

            /*
             * अब current month तक process हो गया।
             */

            $nextYear =
                $targetYear;

            $nextMonth =
                $targetMonth;


            [
                $nextYear,
                $nextMonth
            ] = nextMonth(

                $nextYear,

                $nextMonth

            );


            $nextRunDate =
                getScheduledDate(

                    $nextYear,

                    $nextMonth,

                    $dayOfMonth

                );


            $update =
                $conn->prepare("

                    UPDATE auto_monthly_fees

                    SET

                        last_run_month = ?,

                        last_run_at = NOW(),

                        next_run_date = ?,

                        updated_at = NOW()

                    WHERE id = ?

                ");


            $update->execute([

                $currentMonth,

                $nextRunDate,

                $autoId

            ]);


            $conn->commit();


            $added +=
                $studentAddedCount;


            $results[] = [

                'type' => 'success',

                'student' =>
                    $studentName,

                'message' =>

                    $studentAddedCount
                    .
                    ' monthly fee(s) added successfully.'

            ];

        }
        else {

            $conn->commit();


            $skipped++;

            $results[] = [

                'type' => 'skip',

                'student' =>
                    $studentName,

                'message' =>
                    'No fee is due yet.'

            ];

        }

    }
    catch (Throwable $e) {

        if (
            $conn->inTransaction()
        ) {

            $conn->rollBack();

        }


        $errors++;


        $results[] = [

            'type' => 'error',

            'student' =>
                $studentName,

            'message' =>
                $e->getMessage()

        ];


        error_log(

            "AUTO MONTHLY FEE ERROR"

            .

            " | Auto ID: "
            .
            $autoId

            .

            " | Student ID: "
            .
            $studentId

            .

            " | Error: "
            .
            $e->getMessage()

        );

    }

}


/* =========================================================
   HTML RESULT
========================================================= */

?>

<!DOCTYPE html>

<html lang="hi">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width,initial-scale=1"
>

<title>
Automatic Monthly Fee
</title>

<style>

*{
    box-sizing:border-box;
}

body{

    margin:0;

    padding:30px;

    font-family:
        Arial,
        sans-serif;

    background:
        linear-gradient(
            135deg,
            #eef5ff,
            #f8fbff
        );

    color:#17202a;

}

.container{

    max-width:900px;

    margin:auto;

}

.card{

    background:#fff;

    border-radius:20px;

    padding:28px;

    margin-bottom:20px;

    box-shadow:
        0 12px 35px
        rgba(0,0,0,.08);

}

h1{

    margin-top:0;

}

.subtitle{

    color:#6c757d;

    margin-bottom:25px;

}

.stats{

    display:grid;

    grid-template-columns:
        repeat(4,1fr);

    gap:15px;

}

.stat{

    padding:20px;

    border-radius:15px;

    background:#f7f9fc;

}

.stat-title{

    color:#6c757d;

    font-size:14px;

}

.stat-value{

    font-size:26px;

    font-weight:700;

    margin-top:6px;

}

.success{

    color:#198754;

}

.warning{

    color:#997404;

}

.danger{

    color:#dc3545;

}

.info{

    color:#0d6efd;

}

.result{

    padding:18px;

    border-radius:14px;

    margin-bottom:12px;

}

.result-success{

    background:#d1e7dd;

    color:#0f5132;

}

.result-skip{

    background:#fff3cd;

    color:#664d03;

}

.result-error{

    background:#f8d7da;

    color:#842029;

}

.result strong{

    display:block;

    font-size:17px;

    margin-bottom:5px;

}

.time{

    color:#6c757d;

    line-height:1.8;

}

.btn{

    display:inline-block;

    padding:12px 20px;

    background:#0d6efd;

    color:#fff;

    text-decoration:none;

    border-radius:10px;

    font-weight:700;

}

@media(max-width:700px){

    body{
        padding:15px;
    }

    .stats{

        grid-template-columns:
            repeat(2,1fr);

    }

}

</style>

</head>

<body>

<div class="container">


<div class="card">

<h1>
💰 Automatic Monthly Fee
</h1>

<div class="subtitle">
Auto Fee Processor Result
</div>


<div class="stats">


<div class="stat">

<div class="stat-title">
Auto Fee Settings Checked
</div>

<div class="stat-value info">

<?php
echo $checked;
?>

</div>

</div>


<div class="stat">

<div class="stat-title">
Monthly Fees Added
</div>

<div class="stat-value success">

<?php
echo $added;
?>

</div>

</div>


<div class="stat">

<div class="stat-title">
Skipped
</div>

<div class="stat-value warning">

<?php
echo $skipped;
?>

</div>

</div>


<div class="stat">

<div class="stat-title">
Errors
</div>

<div class="stat-value danger">

<?php
echo $errors;
?>

</div>

</div>


</div>

</div>


<div class="card">

<h2>
Processing Details
</h2>


<?php

if (
    empty($results)
) {

    echo "

        <div class='result result-skip'>

            कोई Active Auto Fee setting नहीं मिली।

        </div>

    ";

}
else {

    foreach (
        $results
        as $result
    ) {

        if (
            $result['type']
            ===
            'success'
        ) {

            echo "

                <div class='result result-success'>

                    <strong>
                        ✅ "
                        .
                        htmlspecialchars(
                            $result['student']
                        )
                        .
                        "
                    </strong>

                    "
                    .
                    htmlspecialchars(
                        $result['message']
                    )
                    .

                "</div>

            ";

        }
        elseif (
            $result['type']
            ===
            'error'
        ) {

            echo "

                <div class='result result-error'>

                    <strong>
                        ❌ "
                        .
                        htmlspecialchars(
                            $result['student']
                        )
                        .
                        "
                    </strong>

                    "
                    .
                    htmlspecialchars(
                        $result['message']
                    )
                    .

                "</div>

            ";

        }
        else {

            echo "

                <div class='result result-skip'>

                    <strong>
                        ⏭️ "
                        .
                        htmlspecialchars(
                            $result['student']
                        )
                        .
                        "
                    </strong>

                    "
                    .
                    htmlspecialchars(
                        $result['message']
                    )
                    .

                "</div>

            ";

        }

    }

}

?>

</div>


<div class="card">

<h2>📱 FCM Diagnostic Result</h2>

<?php

if (empty($fcmDiagnostics)) {

    echo "<div class='result result-skip'>इस run में कोई FCM attempt नहीं हुआ।</div>";

} else {

    foreach ($fcmDiagnostics as $fcm) {

        $status = $fcm['status'] ?? 'UNKNOWN';

        if ($status === 'SENT') {
            $class = 'result-success';
            $icon = '✅';
        } elseif ($status === 'SKIPPED') {
            $class = 'result-skip';
            $icon = '⏭️';
        } else {
            $class = 'result-error';
            $icon = '❌';
        }

        echo "<div class='result {$class}'>";
        echo "<strong>{$icon} " . htmlspecialchars($fcm['student'] ?? 'Student') . "</strong>";
        echo "Token: <b>" . htmlspecialchars($fcm['token'] ?? '') . "</b><br>";
        echo "FCM Status: <b>" . htmlspecialchars($status) . "</b><br>";
        echo "HTTP Code: <b>" . htmlspecialchars((string)($fcm['http_code'] ?? '')) . "</b><br>";
        echo "<div style='margin-top:10px;padding:12px;background:#fff;border-radius:10px;white-space:pre-wrap;word-break:break-word;'>";
        echo htmlspecialchars((string)($fcm['response'] ?? ''));
        echo "</div>";
        echo "</div>";
    }
}

?>

</div>

<div class="card">

<h2>
Processor Time
</h2>

<div class="time">

<strong>
Current Date:
</strong>

<?php
echo htmlspecialchars(
    $currentDate
);
?>

<br>

<strong>
Current Time:
</strong>

<?php
echo htmlspecialchars(
    $currentTime
);
?>

<br>

<strong>
Current Month:
</strong>

<?php
echo htmlspecialchars(
    $currentMonth
);
?>

</div>

</div>


<div class="card">

<a
    href="auto_monthly_fee.php"
    class="btn"
>
← Auto Fees
</a>

</div>


</div>

</body>

</html>