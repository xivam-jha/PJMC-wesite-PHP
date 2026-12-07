<?php
require_once("../../config.php");

$stmt = $conn->prepare("
    SELECT * 
    FROM students 
    WHERE approval_status='Pending' 
    ORDER BY id DESC
");

$stmt->execute();

$students = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
content="width=device-width, initial-scale=1.0">

<title>Pending Students</title>

<!-- Font Awesome -->
<link
rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<style>

/* =========================
   RESET
========================= */

*{
    margin:0;
    padding:0;
    box-sizing:border-box;
}

body{

    font-family:
    Arial,
    Helvetica,
    sans-serif;

    background:
    linear-gradient(
        135deg,
        #eef4ff,
        #f8fafc
    );

    color:#1e293b;

    min-height:100vh;

    padding:20px;
}


/* =========================
   MAIN CONTAINER
========================= */

.container{

    width:100%;

    max-width:1400px;

    margin:auto;
}


/* =========================
   HEADER
========================= */

.page-header{

    background:#ffffff;

    border-radius:18px;

    padding:20px 24px;

    margin-bottom:20px;

    box-shadow:
    0 8px 30px rgba(15,23,42,.08);

    display:flex;

    align-items:center;

    justify-content:space-between;

    gap:15px;

    flex-wrap:wrap;
}

.header-left{

    display:flex;

    align-items:center;

    gap:14px;
}

.header-icon{

    width:52px;

    height:52px;

    border-radius:14px;

    background:
    linear-gradient(
        135deg,
        #2563eb,
        #4f46e5
    );

    color:#ffffff;

    display:flex;

    align-items:center;

    justify-content:center;

    font-size:22px;

    box-shadow:
    0 7px 18px rgba(37,99,235,.22);
}

.page-header h1{

    font-size:22px;

    margin-bottom:4px;

    color:#0f172a;
}

.page-header p{

    font-size:13px;

    color:#64748b;
}


/* =========================
   COUNT BADGE
========================= */

.student-count{

    display:flex;

    align-items:center;

    gap:8px;

    background:#eff6ff;

    color:#2563eb;

    padding:10px 15px;

    border-radius:12px;

    font-size:13px;

    font-weight:bold;

    border:1px solid #dbeafe;
}


/* =========================
   TABLE CARD
========================= */

.table-card{

    background:#ffffff;

    border-radius:18px;

    box-shadow:
    0 8px 30px rgba(15,23,42,.08);

    overflow:hidden;
}


/* =========================
   TABLE RESPONSIVE WRAPPER
========================= */

.table-wrapper{

    width:100%;

    overflow-x:auto;

    -webkit-overflow-scrolling:touch;
}

table{

    width:100%;

    min-width:950px;

    border-collapse:collapse;
}


/* =========================
   TABLE HEADER
========================= */

thead th{

    background:
    linear-gradient(
        135deg,
        #2563eb,
        #4f46e5
    );

    color:#ffffff;

    padding:14px 12px;

    font-size:13px;

    font-weight:600;

    white-space:nowrap;

    border:none;
}


/* =========================
   TABLE BODY
========================= */

tbody td{

    padding:13px 12px;

    border-bottom:1px solid #eef2f7;

    text-align:center;

    font-size:13px;

    color:#334155;

    white-space:nowrap;
}

tbody tr{

    transition:.2s;
}

tbody tr:hover{

    background:#f8fbff;
}

tbody tr:last-child td{

    border-bottom:none;
}


/* =========================
   ID
========================= */

.id-badge{

    display:inline-flex;

    align-items:center;

    justify-content:center;

    min-width:34px;

    height:28px;

    padding:0 8px;

    border-radius:8px;

    background:#f1f5f9;

    color:#475569;

    font-weight:600;

    font-size:12px;
}


/* =========================
   STUDENT NAME
========================= */

.student-name{

    font-weight:600;

    color:#0f172a;
}


/* =========================
   CLASS BADGE
========================= */

.class-badge{

    display:inline-flex;

    align-items:center;

    justify-content:center;

    padding:6px 11px;

    border-radius:8px;

    background:#eef2ff;

    color:#4338ca;

    font-weight:600;

    font-size:12px;
}


/* =========================
   MOBILE BADGE
========================= */

.mobile-number{

    color:#475569;

    font-weight:500;
}


/* =========================
   REFER BY
========================= */

.refer-badge{

    display:inline-flex;

    align-items:center;

    gap:6px;

    padding:7px 11px;

    border-radius:9px;

    background:#ecfdf5;

    color:#047857;

    border:1px solid #a7f3d0;

    font-size:12px;

    font-weight:600;

    max-width:190px;

    overflow:hidden;

    text-overflow:ellipsis;
}

.no-refer{

    color:#94a3b8;

    font-size:13px;
}


/* =========================
   ACTION BUTTONS
========================= */

.actions{

    display:flex;

    align-items:center;

    justify-content:center;

    gap:7px;
}

.action-btn{

    display:inline-flex;

    align-items:center;

    justify-content:center;

    gap:6px;

    padding:8px 12px;

    border-radius:8px;

    color:#ffffff;

    text-decoration:none;

    font-size:12px;

    font-weight:600;

    transition:.2s;

    white-space:nowrap;
}

.action-btn:hover{

    transform:translateY(-1px);

    color:#ffffff;
}

.approve-btn{

    background:#16a34a;

    box-shadow:
    0 4px 10px rgba(22,163,74,.16);
}

.approve-btn:hover{

    background:#15803d;
}

.reject-btn{

    background:#dc2626;

    box-shadow:
    0 4px 10px rgba(220,38,38,.16);
}

.reject-btn:hover{

    background:#b91c1c;
}


/* =========================
   EMPTY STATE
========================= */

.empty-state{

    padding:60px 20px;

    text-align:center;
}

.empty-icon{

    width:70px;

    height:70px;

    margin:0 auto 15px;

    border-radius:50%;

    background:#eff6ff;

    color:#2563eb;

    display:flex;

    align-items:center;

    justify-content:center;

    font-size:28px;
}

.empty-state h3{

    color:#334155;

    font-size:18px;

    margin-bottom:6px;
}

.empty-state p{

    color:#94a3b8;

    font-size:13px;
}


/* =========================
   MOBILE
========================= */

@media(max-width:700px){

    body{

        padding:12px;
    }

    .page-header{

        padding:17px;

        border-radius:15px;

        align-items:flex-start;
    }

    .header-icon{

        width:45px;

        height:45px;

        border-radius:12px;

        font-size:19px;
    }

    .page-header h1{

        font-size:18px;
    }

    .page-header p{

        font-size:11px;
    }

    .student-count{

        width:100%;

        justify-content:center;
    }

    .table-card{

        border-radius:15px;
    }

}


/* =========================
   VERY SMALL MOBILE
========================= */

@media(max-width:400px){

    .page-header{

        padding:15px;
    }

    .header-left{

        gap:10px;
    }

    .page-header h1{

        font-size:16px;
    }

}

</style>

</head>


<body>


<div class="container">


    <!-- =========================
         HEADER
    ========================== -->

    <div class="page-header">

        <div class="header-left">

            <div class="header-icon">

                <i class="fa-solid fa-user-clock"></i>

            </div>

            <div>

                <h1>
                    Pending Students
                </h1>

                <p>
                    New student registrations awaiting approval
                </p>

            </div>

        </div>


        <div class="student-count">

            <i class="fa-solid fa-users"></i>

            <?= count($students); ?>

            Pending Registration

        </div>

    </div>


    <!-- =========================
         TABLE
    ========================== -->

    <div class="table-card">

        <?php if(count($students) > 0){ ?>

        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>

                        <th>ID</th>

                        <th>
                            Student
                        </th>

                        <th>
                            Father Name
                        </th>

                        <th>
                            Class
                        </th>

                        <th>
                            Mobile
                        </th>

                        <th>
                            Refer By
                        </th>

                        <th>
                            Action
                        </th>

                    </tr>

                </thead>


                <tbody>

                <?php foreach($students as $row){ ?>

                    <tr>

                        <!-- ID -->

                        <td>

                            <span class="id-badge">

                                #<?= htmlspecialchars($row['id']); ?>

                            </span>

                        </td>


                        <!-- STUDENT -->

                        <td>

                            <span class="student-name">

                                <?= htmlspecialchars($row['student_name']); ?>

                            </span>

                        </td>


                        <!-- FATHER -->

                        <td>

                            <?= htmlspecialchars($row['father_name']); ?>

                        </td>


                        <!-- CLASS -->

                        <td>

                            <span class="class-badge">

                                Class
                                <?= htmlspecialchars($row['class']); ?>

                            </span>

                        </td>


                        <!-- MOBILE -->

                        <td>

                            <span class="mobile-number">

                                <i class="fa-solid fa-phone"></i>

                                <?= htmlspecialchars($row['mobile']); ?>

                            </span>

                        </td>


                        <!-- REFER BY -->

                        <td>

                            <?php

                            if(!empty($row['refer_by'])){

                            ?>

                                <span
                                class="refer-badge"
                                title="<?= htmlspecialchars($row['refer_by']); ?>">

                                    <i class="fa-solid fa-user-plus"></i>

                                    <?= htmlspecialchars($row['refer_by']); ?>

                                </span>

                            <?php

                            }else{

                            ?>

                                <span class="no-refer">

                                    —

                                </span>

                            <?php

                            }

                            ?>

                        </td>


                        <!-- ACTION -->

                        <td>

                            <div class="actions">

                                <a
                                href="approve.php?id=<?= urlencode($row['id']); ?>"
                                class="action-btn approve-btn">

                                    <i class="fa-solid fa-check"></i>

                                    Approve

                                </a>


                                <a
                                href="reject.php?id=<?= urlencode($row['id']); ?>"
                                class="action-btn reject-btn"

                                onclick="return confirm('Are you sure you want to reject this student?');">

                                    <i class="fa-solid fa-xmark"></i>

                                    Reject

                                </a>

                            </div>

                        </td>

                    </tr>

                <?php } ?>

                </tbody>

            </table>

        </div>


        <?php }else{ ?>


        <!-- =========================
             EMPTY
        ========================== -->

        <div class="empty-state">

            <div class="empty-icon">

                <i class="fa-solid fa-user-check"></i>

            </div>

            <h3>
                No Pending Students
            </h3>

            <p>
                There are currently no registrations waiting for approval.
            </p>

        </div>


        <?php } ?>

    </div>


</div>


</body>

</html>