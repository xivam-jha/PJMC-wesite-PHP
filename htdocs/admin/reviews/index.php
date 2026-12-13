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

require_once __DIR__ . "/../../config.php";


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
   FILTER
   ========================================================= */

$filter = $_GET['status'] ?? 'all';

if (!in_array(
    $filter,
    ['all', 'pending', 'approved', 'rejected'],
    true
)) {
    $filter = 'all';
}


/* =========================================================
   REVIEWS
   ========================================================= */

if ($filter === 'all') {

    $stmt = $conn->query("
        SELECT
            id,
            name,
            class_name,
            review_text,
            rating,
            photo,
            status,
            created_at
        FROM reviews
        ORDER BY
            CASE status
                WHEN 'pending' THEN 0
                WHEN 'approved' THEN 1
                ELSE 2
            END,
            created_at DESC,
            id DESC
    ");

} else {

    $stmt = $conn->prepare("
        SELECT
            id,
            name,
            class_name,
            review_text,
            rating,
            photo,
            status,
            created_at
        FROM reviews
        WHERE status = ?
        ORDER BY created_at DESC, id DESC
    ");

    $stmt->execute([$filter]);
}

$reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);


/* =========================================================
   COUNTS
   ========================================================= */

$countStmt = $conn->query("
    SELECT
        SUM(status = 'pending') AS pending_count,
        SUM(status = 'approved') AS approved_count,
        SUM(status = 'rejected') AS rejected_count
    FROM reviews
");

$counts = $countStmt->fetch(PDO::FETCH_ASSOC) ?: [];

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>
    Reviews Management | PJMC Admin
</title>


<link
    rel="preconnect"
    href="https://fonts.googleapis.com"
>

<link
    rel="preconnect"
    href="https://fonts.gstatic.com"
    crossorigin
>

<link
    href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap"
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

    font-family:
        Poppins,
        Arial,
        sans-serif;

    color:#172033;

    background:#f5f8fc;

}

.page{

    width:min(
        1200px,
        100%
    );

    margin:auto;

    padding:
        25px
        15px
        55px;

}


/* =========================================================
   HEADER
   ========================================================= */

.hero{

    padding:28px;

    color:#fff;

    border-radius:26px;

    background:
        linear-gradient(
            135deg,
            #0f2f75,
            #2563eb
        );

    box-shadow:
        0 22px 55px
        rgba(37,99,235,.18);

}

.hero-top{

    display:flex;

    align-items:center;

    justify-content:space-between;

    gap:15px;

}

.hero h1{

    margin:0;

    font-size:28px;

    font-weight:800;

}

.hero p{

    margin:
        7px
        0
        0;

    color:#dbeafe;

    font-size:13px;

}

.back-home{

    display:inline-flex;

    align-items:center;

    gap:7px;

    padding:
        10px
        14px;

    border-radius:12px;

    color:#fff;

    background:
        rgba(255,255,255,.14);

    border:
        1px solid
        rgba(255,255,255,.22);

    text-decoration:none;

    font-size:11px;

    font-weight:800;

}


/* =========================================================
   FILTERS
   ========================================================= */

.filters{

    display:flex;

    flex-wrap:wrap;

    gap:10px;

    margin:
        20px
        0;

}

.filter{

    display:inline-flex;

    align-items:center;

    gap:6px;

    padding:
        10px
        15px;

    border-radius:12px;

    background:#fff;

    color:#334155;

    border:
        1px solid
        #e2e8f0;

    text-decoration:none;

    font-size:12px;

    font-weight:800;

    transition:.2s ease;

}

.filter:hover{

    transform:
        translateY(-1px);

}

.filter.active{

    color:#fff;

    background:#2563eb;

    border-color:#2563eb;

}


/* =========================================================
   REVIEW LIST
   ========================================================= */

.review-list{

    display:grid;

    gap:15px;

}


/* =========================================================
   CARD
   ========================================================= */

.review-card{

    padding:20px;

    border-radius:20px;

    background:#fff;

    border:
        1px solid
        #e5eaf2;

    box-shadow:
        0 10px 30px
        rgba(15,23,42,.06);

}

.card-top{

    display:flex;

    gap:14px;

    align-items:flex-start;

}

.avatar{

    width:64px;

    height:64px;

    flex:0 0 64px;

    border-radius:50%;

    object-fit:cover;

    border:
        3px solid
        #fff;

    box-shadow:
        0 5px 18px
        rgba(15,23,42,.12);

    background:#eef4ff;

}

.info{

    flex:1;

}

.name{

    font-size:16px;

    font-weight:800;

}

.meta{

    margin-top:3px;

    color:#64748b;

    font-size:11px;

}

.stars{

    margin-top:6px;

    color:#f59e0b;

    letter-spacing:2px;

}


/* =========================================================
   STATUS
   ========================================================= */

.status{

    display:inline-flex;

    margin-top:8px;

    padding:
        6px
        10px;

    border-radius:999px;

    font-size:10px;

    font-weight:800;

}

.pending{

    color:#92400e;

    background:#fef3c7;

}

.approved{

    color:#166534;

    background:#dcfce7;

}

.rejected{

    color:#991b1b;

    background:#fee2e2;

}


/* =========================================================
   REVIEW TEXT
   ========================================================= */

.review-text{

    margin:
        16px
        0;

    padding:
        14px
        15px;

    color:#475569;

    background:#f8fafc;

    border-radius:13px;

    font-size:13px;

    line-height:1.75;

    white-space:normal;

}


/* =========================================================
   ACTION AREA
   ========================================================= */

.actions{

    display:flex;

    flex-wrap:wrap;

    gap:9px;

}


/* =========================================================
   ACTION BUTTON
   ========================================================= */

.action-btn{

    display:inline-flex;

    align-items:center;

    justify-content:center;

    gap:7px;

    min-height:40px;

    padding:
        9px
        15px;

    border-radius:11px;

    text-decoration:none;

    font-size:11px;

    font-weight:800;

    transition:
        transform .2s ease,
        box-shadow .2s ease;

}

.action-btn:hover{

    transform:
        translateY(-2px);

}


/* APPROVE */

.approve-btn{

    color:#166534;

    background:#dcfce7;

    border:
        1px solid
        #bbf7d0;

}

.approve-btn:hover{

    box-shadow:
        0 8px 20px
        rgba(22,101,52,.12);

}


/* REJECT */

.reject-btn{

    color:#92400e;

    background:#fef3c7;

    border:
        1px solid
        #fde68a;

}

.reject-btn:hover{

    box-shadow:
        0 8px 20px
        rgba(146,64,14,.12);

}


/* DELETE */

.delete-btn{

    color:#991b1b;

    background:#fee2e2;

    border:
        1px solid
        #fecaca;

}

.delete-btn:hover{

    box-shadow:
        0 8px 20px
        rgba(153,27,27,.12);

}


/* =========================================================
   EMPTY
   ========================================================= */

.empty{

    padding:
        50px
        20px;

    text-align:center;

    color:#64748b;

    background:#fff;

    border:
        1px solid
        #e5eaf2;

    border-radius:20px;

}

.empty i{

    margin-bottom:12px;

    font-size:34px;

    color:#94a3b8;

}


/* =========================================================
   MOBILE
   ========================================================= */

@media(max-width:650px){

    .page{

        padding:
            15px
            10px
            40px;

    }

    .hero{

        padding:21px;

        border-radius:21px;

    }

    .hero-top{

        align-items:flex-start;

    }

    .hero h1{

        font-size:22px;

    }

    .back-home{

        padding:
            8px
            10px;

    }

    .review-card{

        padding:16px;

    }

    .card-top{

        gap:11px;

    }

    .avatar{

        width:56px;

        height:56px;

        flex-basis:56px;

    }

    .name{

        font-size:14px;

    }

    .actions{

        display:grid;

        grid-template-columns:
            repeat(2,1fr);

    }

    .action-btn{

        width:100%;

    }

    .delete-btn{

        grid-column:
            1 / -1;

    }

}

</style>

</head>


<body>


<div class="page">


    <!-- =================================================
         HEADER
         ================================================= -->

    <div class="hero">

        <div class="hero-top">

            <div>

                <h1>

                    <i
                        class="fa-solid fa-star"
                    ></i>

                    Reviews Management

                </h1>

                <p>

                    Student reviews को manage करें।

                </p>

            </div>


            <a
                href="../../index.php"
                class="back-home"
            >

                <i
                    class="fa-solid fa-house"
                ></i>

                Website

            </a>

        </div>

    </div>


    <!-- =================================================
         FILTERS
         ================================================= -->

    <div class="filters">


        <a
            href="index.php"
            class="filter
            <?php
            echo $filter === 'all'
                ? 'active'
                : '';
            ?>"
        >

            <i
                class="fa-solid fa-layer-group"
            ></i>

            All

        </a>


        <a
            href="?status=pending"
            class="filter
            <?php
            echo $filter === 'pending'
                ? 'active'
                : '';
            ?>"
        >

            <i
                class="fa-solid fa-clock"
            ></i>

            Pending

            (
            <?php
            echo (int)(
                $counts['pending_count']
                ?? 0
            );
            ?>
            )

        </a>


        <a
            href="?status=approved"
            class="filter
            <?php
            echo $filter === 'approved'
                ? 'active'
                : '';
            ?>"
        >

            <i
                class="fa-solid fa-circle-check"
            ></i>

            Approved

            (
            <?php
            echo (int)(
                $counts['approved_count']
                ?? 0
            );
            ?>
            )

        </a>


        <a
            href="?status=rejected"
            class="filter
            <?php
            echo $filter === 'rejected'
                ? 'active'
                : '';
            ?>"
        >

            <i
                class="fa-solid fa-circle-xmark"
            ></i>

            Rejected

            (
            <?php
            echo (int)(
                $counts['rejected_count']
                ?? 0
            );
            ?>
            )

        </a>


    </div>


    <!-- =================================================
         REVIEWS
         ================================================= -->

    <div class="review-list">


        <?php if (!$reviews): ?>


            <div class="empty">

                <i
                    class="fa-regular fa-comment-dots"
                ></i>

                <br>

                अभी कोई review नहीं मिला।

            </div>


        <?php endif; ?>


        <?php foreach (
            $reviews
            as $review
        ): ?>


            <?php

            $photo =
                trim(
                    (string)(
                        $review['photo']
                        ?? ''
                    )
                );


            if ($photo === '') {

                $photo =
                    '../../assets/images/default-student.png';

            } elseif (
                strpos($photo, 'http://') === 0 ||
                strpos($photo, 'https://') === 0
            ) {

                // Keep remote URL

            } else {

                $photo =
                    '../../'
                    . ltrim(
                        $photo,
                        '/'
                    );

            }


            $rating =
                max(
                    1,
                    min(
                        5,
                        (int)(
                            $review['rating']
                            ?? 5
                        )
                    )
                );

            ?>


            <article class="review-card">


                <div class="card-top">


                    <img

                        src="<?php
                        echo h($photo);
                        ?>"

                        class="avatar"

                        alt="<?php
                        echo h(
                            $review['name']
                        );
                        ?>"

                        loading="lazy"

                        onerror="
                            this.onerror=null;
                            this.src='../../assets/images/default-student.png';
                        "

                    >


                    <div class="info">


                        <div class="name">

                            <?php
                            echo h(
                                $review['name']
                            );
                            ?>

                        </div>


                        <div class="meta">

                            <?php
                            echo h(
                                $review['class_name']
                                ?: 'Student'
                            );
                            ?>

                            •
                            
                            <?php
                            echo h(
                                $review['created_at']
                            );
                            ?>

                        </div>


                        <div class="stars">

                            <?php

                            echo str_repeat(
                                '★',
                                $rating
                            );

                            echo str_repeat(
                                '☆',
                                5 - $rating
                            );

                            ?>

                        </div>


                        <span
                            class="status
                            <?php
                            echo h(
                                $review['status']
                            );
                            ?>"
                        >

                            <?php
                            echo strtoupper(
                                h(
                                    $review['status']
                                )
                            );
                            ?>

                        </span>


                    </div>

                </div>


                <div class="review-text">

                    <?php

                    echo nl2br(
                        h(
                            $review['review_text']
                        )
                    );

                    ?>

                </div>


                <!-- =====================================
                     DIRECT ACTION BUTTONS
                     ===================================== -->

                <div class="actions">


                    <?php
                    if (
                        $review['status']
                        !== 'approved'
                    ):
                    ?>

                        <a

                            href="action.php?action=approve&id=<?php
                            echo (int)$review['id'];
                            ?>"

                            class="
                                action-btn
                                approve-btn
                            "

                            onclick="
                                return confirm(
                                    'क्या आप इस review को approve करना चाहते हैं?'
                                );
                            "

                        >

                            <i
                                class="fa-solid fa-check"
                            ></i>

                            Approve

                        </a>

                    <?php endif; ?>


                    <?php
                    if (
                        $review['status']
                        !== 'rejected'
                    ):
                    ?>

                        <a

                            href="action.php?action=reject&id=<?php
                            echo (int)$review['id'];
                            ?>"

                            class="
                                action-btn
                                reject-btn
                            "

                            onclick="
                                return confirm(
                                    'क्या आप इस review को reject करना चाहते हैं?'
                                );
                            "

                        >

                            <i
                                class="fa-solid fa-ban"
                            ></i>

                            Reject

                        </a>

                    <?php endif; ?>


                    <a

                        href="action.php?action=delete&id=<?php
                        echo (int)$review['id'];
                        ?>"

                        class="
                            action-btn
                            delete-btn
                        "

                        onclick="
                            return confirm(
                                'यह review permanently delete हो जाएगा। क्या आप sure हैं?'
                            );
                        "

                    >

                        <i
                            class="fa-solid fa-trash"
                        ></i>

                        Delete

                    </a>


                </div>


            </article>


        <?php endforeach; ?>


    </div>


</div>


</body>

</html>