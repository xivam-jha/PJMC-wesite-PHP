<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();


/* =========================================================
   ADMIN LOGIN CHECK
========================================================= */

if (!isset($_SESSION['admin_id'])) {

    header("Location:../login.php");
    exit;

}


require_once("../../config.php");


/* =========================================================
   GET ID
========================================================= */

$id = (int)($_GET['id'] ?? 0);


if ($id <= 0) {

    $_SESSION['error'] =
        "Invalid Auto Fee ID.";

    header("Location:auto_monthly_fee.php");
    exit;

}


/* =========================================================
   CHECK AUTO FEE EXISTS
========================================================= */

try {

    $check = $conn->prepare("

        SELECT

            a.id,

            a.student_id,

            a.amount,

            a.day_of_month,

            a.run_time,

            a.status,

            s.student_name,

            s.class,

            s.admission_no

        FROM auto_monthly_fees a

        LEFT JOIN students s

            ON s.id = a.student_id

        WHERE a.id = ?

        LIMIT 1

    ");


    $check->execute([

        $id

    ]);


    $autoFee =
        $check->fetch(
            PDO::FETCH_ASSOC
        );


    if (!$autoFee) {

        $_SESSION['error'] =
            "Auto Fee setting not found.";

        header(
            "Location:auto_monthly_fee.php"
        );

        exit;

    }


    /* =====================================================
       DELETE ONLY AUTO FEE SETTING
       
       Fees Ledger/history को touch नहीं करेंगे।
    ===================================================== */

    $delete = $conn->prepare("

        DELETE FROM auto_monthly_fees

        WHERE id = ?

        LIMIT 1

    ");


    $delete->execute([

        $id

    ]);


    if ($delete->rowCount() > 0) {

        $_SESSION['success'] =

            "Auto Fee deleted successfully for "
            .
            (
                $autoFee['student_name']
                ??
                'Student'
            )
            .
            ".";

    }
    else {

        $_SESSION['error'] =
            "Auto Fee could not be deleted.";

    }


}
catch (PDOException $e) {

    $_SESSION['error'] =

        "Database Error: "
        .
        $e->getMessage();

}


/* =========================================================
   REDIRECT
========================================================= */

header(
    "Location:auto_monthly_fee.php"
);

exit;

?>