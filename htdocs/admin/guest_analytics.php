<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

/*
|--------------------------------------------------------------------------
| PJMC GUEST ANALYTICS
|--------------------------------------------------------------------------
|
| Actual app_analytics table:
|
| id
| visitor_id
| student_id
| mode
| event_name
| page_path
| created_at
|
| IMPORTANT:
| - This page is for analytics viewing.
| - No admin session check is added right now.
| - Add your existing admin security later.
|--------------------------------------------------------------------------
*/


/*
|--------------------------------------------------------------------------
| DATABASE
|--------------------------------------------------------------------------
*/

require_once("../config.php");


/*
|--------------------------------------------------------------------------
| HELPER
|--------------------------------------------------------------------------
*/

function esc($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}


/*
|--------------------------------------------------------------------------
| TOTAL GUEST EVENTS
|--------------------------------------------------------------------------
*/

$totalGuestEvents = 0;

try {

    $stmt = $conn->query("
        SELECT COUNT(*)
        FROM app_analytics
        WHERE mode = 'guest'
    ");

    $totalGuestEvents =
        (int)$stmt->fetchColumn();

} catch (Throwable $e) {

    error_log(
        "Guest Analytics Total Error: " .
        $e->getMessage()
    );
}


/*
|--------------------------------------------------------------------------
| UNIQUE GUESTS
|--------------------------------------------------------------------------
*/

$uniqueGuests = 0;

try {

    $stmt = $conn->query("
        SELECT COUNT(DISTINCT visitor_id)
        FROM app_analytics
        WHERE mode = 'guest'
    ");

    $uniqueGuests =
        (int)$stmt->fetchColumn();

} catch (Throwable $e) {

    error_log(
        "Guest Analytics Unique Error: " .
        $e->getMessage()
    );
}


/*
|--------------------------------------------------------------------------
| TODAY UNIQUE GUESTS
|--------------------------------------------------------------------------
*/

$todayGuests = 0;

try {

    $stmt = $conn->query("
        SELECT COUNT(DISTINCT visitor_id)
        FROM app_analytics
        WHERE mode = 'guest'
          AND DATE(created_at) = CURDATE()
    ");

    $todayGuests =
        (int)$stmt->fetchColumn();

} catch (Throwable $e) {

    error_log(
        "Guest Analytics Today Error: " .
        $e->getMessage()
    );
}


/*
|--------------------------------------------------------------------------
| LOGIN CLICKS
|--------------------------------------------------------------------------
*/

$loginClicks = 0;

try {

    $stmt = $conn->query("
        SELECT COUNT(*)
        FROM app_analytics
        WHERE mode = 'guest'
          AND event_name = 'guest_login_click'
    ");

    $loginClicks =
        (int)$stmt->fetchColumn();

} catch (Throwable $e) {

    error_log(
        "Guest Analytics Login Click Error: " .
        $e->getMessage()
    );
}


/*
|--------------------------------------------------------------------------
| TODAY TOTAL EVENTS
|--------------------------------------------------------------------------
*/

$todayEvents = 0;

try {

    $stmt = $conn->query("
        SELECT COUNT(*)
        FROM app_analytics
        WHERE mode = 'guest'
          AND DATE(created_at) = CURDATE()
    ");

    $todayEvents =
        (int)$stmt->fetchColumn();

} catch (Throwable $e) {

    error_log(
        "Guest Analytics Today Events Error: " .
        $e->getMessage()
    );
}


/*
|--------------------------------------------------------------------------
| DASHBOARD OPENS
|--------------------------------------------------------------------------
*/

$dashboardOpens = 0;

try {

    $stmt = $conn->query("
        SELECT COUNT(*)
        FROM app_analytics
        WHERE mode = 'guest'
          AND event_name = 'guest_dashboard_open'
    ");

    $dashboardOpens =
        (int)$stmt->fetchColumn();

} catch (Throwable $e) {

    error_log(
        "Guest Dashboard Open Error: " .
        $e->getMessage()
    );
}


/*
|--------------------------------------------------------------------------
| MOST USED ACTIVITIES
|--------------------------------------------------------------------------
*/

$activities = [];

try {

    $stmt = $conn->query("
        SELECT
            event_name,
            COUNT(*) AS total
        FROM app_analytics
        WHERE mode = 'guest'
        GROUP BY event_name
        ORDER BY total DESC
        LIMIT 15
    ");

    $activities =
        $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    error_log(
        "Guest Activities Error: " .
        $e->getMessage()
    );
}


/*
|--------------------------------------------------------------------------
| MOST VISITED PAGES
|--------------------------------------------------------------------------
*/

$pages = [];

try {

    $stmt = $conn->query("
        SELECT
            page_path,
            COUNT(*) AS total
        FROM app_analytics
        WHERE mode = 'guest'
          AND page_path IS NOT NULL
          AND page_path <> ''
        GROUP BY page_path
        ORDER BY total DESC
        LIMIT 15
    ");

    $pages =
        $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    error_log(
        "Guest Pages Error: " .
        $e->getMessage()
    );
}


/*
|--------------------------------------------------------------------------
| RECENT GUEST ACTIVITY
|--------------------------------------------------------------------------
*/

$recentGuests = [];

try {

    $stmt = $conn->query("
        SELECT
            id,
            visitor_id,
            student_id,
            mode,
            event_name,
            page_path,
            created_at
        FROM app_analytics
        WHERE mode = 'guest'
        ORDER BY id DESC
        LIMIT 100
    ");

    $recentGuests =
        $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    error_log(
        "Guest Recent Activity Error: " .
        $e->getMessage()
    );
}


/*
|--------------------------------------------------------------------------
| MOST RECENT UNIQUE VISITORS
|--------------------------------------------------------------------------
|
| एक visitor की सबसे recent activity.
|--------------------------------------------------------------------------
*/

$recentVisitors = [];

try {

    $stmt = $conn->query("
        SELECT
            visitor_id,
            MAX(created_at) AS last_seen,
            COUNT(*) AS total_events
        FROM app_analytics
        WHERE mode = 'guest'
        GROUP BY visitor_id
        ORDER BY last_seen DESC
        LIMIT 30
    ");

    $recentVisitors =
        $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    error_log(
        "Guest Recent Visitors Error: " .
        $e->getMessage()
    );
}


/*
|--------------------------------------------------------------------------
| GUEST LOGIN CONVERSION
|--------------------------------------------------------------------------
|
| यह exact login conversion नहीं है, सिर्फ Guest से Login button
| clicks का count है। क्योंकि guest session और student login को
| अभी अलग visitor flow के रूप में रखा गया है।
|--------------------------------------------------------------------------
*/

$conversionRate = 0;

if ($uniqueGuests > 0) {

    $conversionRate =
        ($loginClicks / $uniqueGuests) * 100;

    /*
    |--------------------------------------------------------------------------
    | Maximum display 100%
    |--------------------------------------------------------------------------
    */

    if ($conversionRate > 100) {
        $conversionRate = 100;
    }
}

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<meta
    http-equiv="refresh"
    content="60"
>

<title>
    Guest Analytics - PJMC
</title>


<style>

/* =========================================================
   RESET
   ========================================================= */

*{

    margin:0;

    padding:0;

    box-sizing:border-box;
}


/* =========================================================
   BODY
   ========================================================= */

body{

    min-height:100vh;

    background:#f4f6f9;

    color:#263238;

    font-family:
        Arial,
        Helvetica,
        sans-serif;

    padding:20px;
}


/* =========================================================
   MAIN
   ========================================================= */

.container{

    width:100%;

    max-width:1280px;

    margin:0 auto;
}


/* =========================================================
   HEADER
   ========================================================= */

.header{

    background:#fff;

    padding:23px 25px;

    border-radius:16px;

    margin-bottom:20px;

    box-shadow:
        0 7px 25px
        rgba(0,0,0,.06);
}


.header-top{

    display:flex;

    align-items:center;

    justify-content:space-between;

    gap:15px;
}


.header h1{

    color:#243b53;

    font-size:27px;

    margin-bottom:5px;
}


.header p{

    color:#7d8997;

    font-size:13px;
}


.refresh-box{

    padding:
        8px
        12px;

    border-radius:10px;

    background:#f4f7fb;

    color:#697586;

    font-size:11px;

    white-space:nowrap;
}


/* =========================================================
   STAT CARDS
   ========================================================= */

.stats{

    display:grid;

    grid-template-columns:
        repeat(6,1fr);

    gap:14px;

    margin-bottom:20px;
}


.stat{

    background:#fff;

    padding:18px;

    min-height:120px;

    border-radius:15px;

    box-shadow:
        0 7px 25px
        rgba(0,0,0,.06);
}


.stat-title{

    color:#84909d;

    font-size:10px;

    font-weight:800;

    text-transform:uppercase;

    letter-spacing:.04em;

    margin-bottom:11px;
}


.stat-value{

    color:#243b53;

    font-size:27px;

    font-weight:800;
}


.stat-sub{

    color:#9aa3ae;

    font-size:10px;

    margin-top:5px;
}


/* =========================================================
   TWO COLUMNS
   ========================================================= */

.two-column{

    display:grid;

    grid-template-columns:
        1fr
        1fr;

    gap:20px;

    margin-bottom:20px;
}


/* =========================================================
   CARD
   ========================================================= */

.card{

    background:#fff;

    padding:21px;

    border-radius:15px;

    box-shadow:
        0 7px 25px
        rgba(0,0,0,.06);
}


.card h2{

    color:#243b53;

    font-size:18px;

    margin-bottom:17px;
}


/* =========================================================
   ACTIVITY ROW
   ========================================================= */

.activity-row{

    display:flex;

    align-items:center;

    justify-content:space-between;

    gap:12px;

    padding:
        11px
        0;

    border-bottom:
        1px solid
        #edf0f3;
}


.activity-row:last-child{

    border-bottom:0;
}


.activity-name{

    color:#596777;

    font-size:12px;

    word-break:break-word;
}


.activity-count{

    min-width:38px;

    text-align:center;

    padding:
        5px
        8px;

    border-radius:20px;

    background:#edf2ff;

    color:#536fd8;

    font-size:11px;

    font-weight:800;
}


/* =========================================================
   PAGE ROW
   ========================================================= */

.page-row{

    display:flex;

    align-items:center;

    justify-content:space-between;

    gap:12px;

    padding:
        11px
        0;

    border-bottom:
        1px solid
        #edf0f3;
}


.page-row:last-child{

    border-bottom:0;
}


.page-name{

    color:#596777;

    font-size:12px;

    word-break:break-word;
}


.page-count{

    min-width:38px;

    text-align:center;

    padding:
        5px
        8px;

    border-radius:20px;

    background:#edf7f1;

    color:#4f8b69;

    font-size:11px;

    font-weight:800;
}


/* =========================================================
   TABLE
   ========================================================= */

.table-card{

    background:#fff;

    padding:21px;

    border-radius:15px;

    margin-bottom:20px;

    box-shadow:
        0 7px 25px
        rgba(0,0,0,.06);
}


.table-card h2{

    color:#243b53;

    font-size:18px;

    margin-bottom:17px;
}


.table-wrap{

    width:100%;

    overflow-x:auto;
}


table{

    width:100%;

    min-width:850px;

    border-collapse:collapse;
}


th{

    background:#f7f8fa;

    color:#778391;

    font-size:10px;

    text-transform:uppercase;

    letter-spacing:.03em;

    text-align:left;

    padding:
        11px
        10px;

    white-space:nowrap;
}


td{

    border-bottom:
        1px solid
        #edf0f3;

    padding:
        11px
        10px;

    color:#56616f;

    font-size:11px;

    vertical-align:top;
}


tr:hover td{

    background:#fafbfc;
}


/* =========================================================
   VISITOR ID
   ========================================================= */

.visitor-id{

    color:#536fd8;

    font-family:
        Consolas,
        monospace;

    font-size:10px;

    word-break:break-all;
}


/* =========================================================
   EVENT BADGE
   ========================================================= */

.event-badge{

    display:inline-block;

    max-width:220px;

    padding:
        5px
        8px;

    border-radius:20px;

    background:#eef2ff;

    color:#526ed6;

    font-size:10px;

    font-weight:700;
}


/* =========================================================
   MODE BADGE
   ========================================================= */

.mode-badge{

    display:inline-block;

    padding:
        5px
        8px;

    border-radius:20px;

    background:#edf7f1;

    color:#4e8d69;

    font-size:9px;

    font-weight:800;
}


/* =========================================================
   VISITOR GRID
   ========================================================= */

.visitor-grid{

    display:grid;

    grid-template-columns:
        repeat(3,1fr);

    gap:12px;
}


.visitor-card{

    padding:15px;

    border-radius:13px;

    background:#f9fafb;

    border:
        1px solid
        #eef1f4;
}


.visitor-card .id{

    font-family:
        Consolas,
        monospace;

    color:#536fd8;

    font-size:10px;

    word-break:break-all;

    margin-bottom:8px;
}


.visitor-card .seen{

    color:#7d8794;

    font-size:10px;

    line-height:1.5;
}


.visitor-card .events{

    margin-top:5px;

    color:#4f8b69;

    font-size:11px;

    font-weight:800;
}


/* =========================================================
   EMPTY
   ========================================================= */

.empty{

    padding:28px 10px;

    text-align:center;

    color:#909ba8;

    font-size:12px;
}


/* =========================================================
   MOBILE
   ========================================================= */

@media(max-width:1100px){

    .stats{

        grid-template-columns:
            repeat(3,1fr);
    }

    .visitor-grid{

        grid-template-columns:
            repeat(2,1fr);
    }

}


@media(max-width:700px){

    body{

        padding:10px;
    }


    .header-top{

        align-items:flex-start;

        flex-direction:column;
    }


    .header h1{

        font-size:22px;
    }


    .stats{

        grid-template-columns:
            repeat(2,1fr);
    }


    .two-column{

        grid-template-columns:
            1fr;
    }


    .visitor-grid{

        grid-template-columns:
            1fr;
    }

}


@media(max-width:420px){

    .stats{

        grid-template-columns:
            1fr;
    }

}

</style>

</head>


<body>


<div class="container">


<!-- =========================================================
     HEADER
     ========================================================= -->

<div class="header">


    <div class="header-top">


        <div>

            <h1>
                Guest Analytics
            </h1>

            <p>
                PJMC Student App — Guest Mode Activity
            </p>

        </div>


        <div class="refresh-box">

            Auto refresh:
            60 seconds

        </div>


    </div>


</div>


<!-- =========================================================
     STATISTICS
     ========================================================= -->

<div class="stats">


    <!-- TOTAL EVENTS -->

    <div class="stat">

        <div class="stat-title">
            Total Guest Events
        </div>

        <div class="stat-value">

            <?php

            echo number_format(
                $totalGuestEvents
            );

            ?>

        </div>

        <div class="stat-sub">
            All recorded actions
        </div>

    </div>


    <!-- UNIQUE GUESTS -->

    <div class="stat">

        <div class="stat-title">
            Unique Guests
        </div>

        <div class="stat-value">

            <?php

            echo number_format(
                $uniqueGuests
            );

            ?>

        </div>

        <div class="stat-sub">
            Unique visitor IDs
        </div>

    </div>


    <!-- TODAY -->

    <div class="stat">

        <div class="stat-title">
            Today's Guests
        </div>

        <div class="stat-value">

            <?php

            echo number_format(
                $todayGuests
            );

            ?>

        </div>

        <div class="stat-sub">
            Unique visitors today
        </div>

    </div>


    <!-- LOGIN -->

    <div class="stat">

        <div class="stat-title">
            Login Clicks
        </div>

        <div class="stat-value">

            <?php

            echo number_format(
                $loginClicks
            );

            ?>

        </div>

        <div class="stat-sub">
            Guest login button clicks
        </div>

    </div>


    <!-- DASHBOARD -->

    <div class="stat">

        <div class="stat-title">
            Dashboard Opens
        </div>

        <div class="stat-value">

            <?php

            echo number_format(
                $dashboardOpens
            );

            ?>

        </div>

        <div class="stat-sub">
            Guest dashboard opens
        </div>

    </div>


    <!-- CONVERSION -->

    <div class="stat">

        <div class="stat-title">
            Login Click Rate
        </div>

        <div class="stat-value">

            <?php

            echo number_format(
                $conversionRate,
                1
            );

            ?>%

        </div>

        <div class="stat-sub">
            Clicks ÷ unique guests
        </div>

    </div>


</div>


<!-- =========================================================
     ACTIVITY + PAGES
     ========================================================= -->

<div class="two-column">


    <!-- ACTIVITIES -->

    <div class="card">

        <h2>
            Most Used Guest Activities
        </h2>


        <?php

        if(empty($activities)){

        ?>

            <div class="empty">
                No guest activity yet.
            </div>

        <?php

        }else{

            foreach(
                $activities
                as $activity
            ){

        ?>

            <div class="activity-row">


                <div class="activity-name">

                    <?php

                    echo esc(
                        $activity['event_name']
                    );

                    ?>

                </div>


                <div class="activity-count">

                    <?php

                    echo number_format(
                        (int)$activity['total']
                    );

                    ?>

                </div>


            </div>

        <?php

            }

        }

        ?>

    </div>


    <!-- PAGES -->

    <div class="card">

        <h2>
            Most Visited Guest Pages
        </h2>


        <?php

        if(empty($pages)){

        ?>

            <div class="empty">
                No page activity yet.
            </div>

        <?php

        }else{

            foreach(
                $pages
                as $page
            ){

        ?>

            <div class="page-row">


                <div class="page-name">

                    <?php

                    echo esc(
                        $page['page_path']
                    );

                    ?>

                </div>


                <div class="page-count">

                    <?php

                    echo number_format(
                        (int)$page['total']
                    );

                    ?>

                </div>


            </div>

        <?php

            }

        }

        ?>

    </div>


</div>


<!-- =========================================================
     RECENT UNIQUE VISITORS
     ========================================================= -->

<div class="card table-card">

    <h2>
        Recent Guest Visitors
    </h2>


    <div class="visitor-grid">


        <?php

        if(empty($recentVisitors)){

        ?>

            <div
                class="empty"
                style="grid-column:1/-1;"
            >
                No guest visitors found.
            </div>

        <?php

        }else{

            foreach(
                $recentVisitors
                as $visitor
            ){

        ?>

            <div class="visitor-card">


                <div class="id">

                    <?php

                    echo esc(
                        $visitor['visitor_id']
                    );

                    ?>

                </div>


                <div class="seen">

                    Last Seen:

                    <br>

                    <?php

                    echo esc(
                        $visitor['last_seen']
                    );

                    ?>

                </div>


                <div class="events">

                    <?php

                    echo number_format(
                        (int)$visitor['total_events']
                    );

                    ?>

                    events

                </div>


            </div>

        <?php

            }

        }

        ?>


    </div>

</div>


<!-- =========================================================
     RECENT ACTIVITY TABLE
     ========================================================= -->

<div class="table-card">


    <h2>
        Recent Guest Activity
    </h2>


    <div class="table-wrap">


        <table>


            <thead>

                <tr>

                    <th>
                        ID
                    </th>

                    <th>
                        Visitor ID
                    </th>

                    <th>
                        Event
                    </th>

                    <th>
                        Page Path
                    </th>

                    <th>
                        Student ID
                    </th>

                    <th>
                        Mode
                    </th>

                    <th>
                        Date / Time
                    </th>

                </tr>

            </thead>


            <tbody>


            <?php

            if(empty($recentGuests)){

            ?>

                <tr>

                    <td
                        colspan="7"
                        class="empty"
                    >

                        No guest activity found.

                    </td>

                </tr>

            <?php

            }else{

                foreach(
                    $recentGuests
                    as $guest
                ){

            ?>

                <tr>


                    <td>

                        <?php

                        echo (int)(
                            $guest['id']
                            ?? 0
                        );

                        ?>

                    </td>


                    <td>

                        <div class="visitor-id">

                            <?php

                            echo esc(
                                $guest['visitor_id']
                            );

                            ?>

                        </div>

                    </td>


                    <td>

                        <span class="event-badge">

                            <?php

                            echo esc(
                                $guest['event_name']
                            );

                            ?>

                        </span>

                    </td>


                    <td>

                        <?php

                        echo esc(
                            $guest['page_path']
                            ?? '-'
                        );

                        ?>

                    </td>


                    <td>

                        <?php

                        echo esc(
                            $guest['student_id']
                            ?? '-'
                        );

                        ?>

                    </td>


                    <td>

                        <span class="mode-badge">

                            <?php

                            echo esc(
                                $guest['mode']
                            );

                            ?>

                        </span>

                    </td>


                    <td>

                        <?php

                        echo esc(
                            $guest['created_at']
                        );

                        ?>

                    </td>


                </tr>

            <?php

                }

            }

            ?>


            </tbody>


        </table>


    </div>


</div>


</div>


</body>

</html>