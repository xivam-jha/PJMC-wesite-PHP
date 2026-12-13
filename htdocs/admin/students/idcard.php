<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location:../login.php");
    exit;
}

require_once("../../config.php");

if (empty($_GET['id'])) {
    die("Invalid Student");
}

$id = (int)$_GET['id'];

$stmt = $conn->prepare("SELECT * FROM students WHERE id=?");
$stmt->execute([$id]);

$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    die("Student Not Found");
}

/* =========================================================
   STUDENT PHOTO
========================================================= */

$photo = "../../assets/images/default-user.png";

if (
    !empty($student['photo']) &&
    file_exists("../../uploads/students/" . $student['photo'])
) {
    $photo = "../../uploads/students/" . $student['photo'];
}

/* =========================================================
   QR VERIFICATION
========================================================= */

$verify = "https://shivamonline.gt.tc/student/profile.php?id=" . $student['id'];

$qr = "https://api.qrserver.com/v1/create-qr-code/?size=250x250&data=" . urlencode($verify);

/* =========================================================
   AADHAAR MASK
   Only last 4 digits visible
========================================================= */

$aadhaar = preg_replace(
    '/[^0-9]/',
    '',
    $student['aadhaar_number'] ?? ''
);

if (strlen($aadhaar) === 12) {
    $maskedAadhaar = '********' . substr($aadhaar, -4);
} else {
    $maskedAadhaar = '-';
}

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Student Smart ID Card</title>

<link rel="stylesheet"
      href="../../assets/css/idcard.css">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<style>

/* =========================================================
   EASY PHOTO POSITION CONTROL
   Photo remains in the existing LEFT-SIDE area and is
   centered inside that area.
========================================================= */

:root {

    --photo-x: 0px;
    /* + value = RIGHT
       - value = LEFT */

    --photo-y: 0px;
    /* + value = DOWN
       - value = UP */

}


/* =========================================================
   CIRCULAR LOGO
========================================================= */

.logo img {

    width: 65px;

    height: 65px;

    object-fit: cover;

    border-radius: 50%;

    display: block;

    border: 3px solid #ffffff;

    box-shadow:
        0 3px 10px rgba(0,0,0,0.20);

}


/* =========================================================
   INSTITUTE HEADER
========================================================= */

.title {

    flex: 1;

    min-width: 0;

    overflow: visible;

}


/* =========================================================
   INSTITUTE NAME
   COMPLETE NAME IN ONE LINE
========================================================= */

.title h2 {

    margin: 0;

    padding: 0;

    white-space: nowrap;

    font-size: 13px;

    line-height: 1.15;

    letter-spacing: -0.25px;

    font-weight: 700;

    width: max-content;

}


/* =========================================================
   CITY / ADDRESS
========================================================= */

.title p {

    margin-top: 2px;

    margin-bottom: 4px;

}


/* =========================================================
   STUDENT PHOTO POSITION
   Keep the photo on the LEFT side, but center it both
   horizontally and vertically inside the existing photo area.
========================================================= */

.photo {

    display: flex !important;
    align-items: center !important;
    justify-content: center !important;

    transform:
        translate(
            var(--photo-x),
            var(--photo-y)
        );

}

.photo img {
    display: block !important;
    margin: 0 !important;
}


/* =========================================================
   MOBILE
========================================================= */

@media (max-width: 600px) {

    .logo img {

        width: 60px;

        height: 60px;

    }

    .title h2 {

        font-size: 12px;

        white-space: nowrap;

        letter-spacing: -0.3px;

    }

    .photo {

        display: flex !important;
        align-items: center !important;
        justify-content: center !important;

        transform:
            translate(
                var(--photo-x),
                var(--photo-y)
            );

    }

}

</style>

</head>


<body>


<div class="wrapper">


<!-- =====================================================
     FRONT CARD
===================================================== -->

<div class="card front">


    <!-- HEADER -->

    <div class="top">


        <!-- LOGO -->

        <div class="logo">

            <img
                src="../../assets/images/logo.png"
                alt="Institute Logo">

        </div>


        <!-- TITLE -->

        <div class="title">

            <h2>
                Pawan Jha Mathematics Classes
            </h2>

            <p>
                Sukhpur, Supaul (Bihar)
            </p>

            <span>
                STUDENT IDENTITY CARD
            </span>

        </div>

    </div>


    <!-- YELLOW STRIP -->

    <div class="yellow-strip"></div>


    <!-- =================================================
         STUDENT PHOTO
    ================================================= -->

    <div class="photo">

        <img
            src="<?php echo htmlspecialchars($photo); ?>"
            alt="Student Photo">

    </div>


    <!-- =================================================
         STUDENT DETAILS
    ================================================= -->

    <div class="details">

        <table>


            <tr>

                <td>
                    Name
                </td>

                <td>
                    <?=htmlspecialchars(
                        $student['student_name'] ?? '-'
                    )?>
                </td>

            </tr>


            <tr>

                <td>
                    Admission
                </td>

                <td>
                    <?=htmlspecialchars(
                        $student['admission_no'] ?? '-'
                    )?>
                </td>

            </tr>


            <tr>

                <td>
                    Father
                </td>

                <td>
                    <?=htmlspecialchars(
                        $student['father_name'] ?? '-'
                    )?>
                </td>

            </tr>


            <tr>

                <td>
                    Class
                </td>

                <td>
                    <?=htmlspecialchars(
                        $student['class'] ?? '-'
                    )?>
                </td>

            </tr>


            <tr>

                <td>
                    Section
                </td>

                <td>
                    <?=htmlspecialchars(
                        $student['section'] ?? '-'
                    )?>
                </td>

            </tr>


            <tr>

                <td>
                    Roll
                </td>

                <td>
                    <?=htmlspecialchars(
                        $student['roll_no'] ?? '-'
                    )?>
                </td>

            </tr>


            <tr>

                <td>
                    Mobile
                </td>

                <td>
                    <?=htmlspecialchars(
                        $student['mobile'] ?? '-'
                    )?>
                </td>

            </tr>


            <!-- AADHAAR -->

            <tr>

                <td>
                    Aadhaar
                </td>

                <td>
                    <?=htmlspecialchars(
                        $maskedAadhaar
                    )?>
                </td>

            </tr>


        </table>

    </div>


    <!-- =================================================
         QR CODE
    ================================================= -->

    <div class="qr">

        <img
            src="<?php echo htmlspecialchars($qr); ?>"
            alt="QR Code">

        <div class="vertical">

            SCAN TO VERIFY

        </div>

    </div>


    <!-- =================================================
         SIGNATURE + STAMP
    ================================================= -->

    <div class="bottom">


        <!-- DIRECTOR -->

        <div class="director">

            <img
                src="../../assets/images/signature.png"
                alt="Director Signature">

            <p>
                Director
            </p>

        </div>


        <!-- STAMP -->

        <div class="stamp">

            <img
                src="../../assets/images/stamp.png"
                alt="Institute Stamp">

            <p>
                Institute Seal
            </p>

        </div>


    </div>


    <!-- =================================================
         FRONT FOOTER
    ================================================= -->

    <div class="footer">

        <span>
            Session : 2026-27
        </span>

        <span>

            <i class="fa-solid fa-globe"></i>

            www.shivamonline.gt.tc

        </span>

    </div>


</div>



<!-- =====================================================
     BACK CARD
===================================================== -->

<div class="card back">


    <!-- BACK HEADER -->

    <div class="back-header">

        <h2>
            Student Information
        </h2>

        <p>
            Back Side
        </p>

    </div>


    <!-- BACK BODY -->

    <div class="back-body">


        <table>


            <tr>

                <td>
                    Student
                </td>

                <td>
                    <?=htmlspecialchars(
                        $student['student_name'] ?? '-'
                    )?>
                </td>

            </tr>


            <tr>

                <td>
                    Father
                </td>

                <td>
                    <?=htmlspecialchars(
                        $student['father_name'] ?? '-'
                    )?>
                </td>

            </tr>


            <tr>

                <td>
                    Mother
                </td>

                <td>
                    <?=htmlspecialchars(
                        $student['mother_name'] ?? '-'
                    )?>
                </td>

            </tr>


            <tr>

                <td>
                    DOB
                </td>

                <td>
                    <?=htmlspecialchars(
                        $student['dob'] ?? '-'
                    )?>
                </td>

            </tr>


            <tr>

                <td>
                    Gender
                </td>

                <td>
                    <?=htmlspecialchars(
                        $student['gender'] ?? '-'
                    )?>
                </td>

            </tr>


            <tr>

                <td>
                    Address
                </td>

                <td>
                    <?=nl2br(
                        htmlspecialchars(
                            $student['address'] ?? '-'
                        )
                    )?>
                </td>

            </tr>


            <tr>

                <td>
                    Status
                </td>

                <td>
                    <?=htmlspecialchars(
                        $student['status'] ?? '-'
                    )?>
                </td>

            </tr>


        </table>


        <!-- =================================================
             IMPORTANT RULES
        ================================================= -->

        <div class="rules">

            <h4>

                <i class="fa-solid fa-circle-info"></i>

                Important Rules

            </h4>


            <ul>

                <li>
                    Carry this ID Card daily.
                </li>

                <li>
                    Keep this card safe.
                </li>

                <li>
                    Non-transferable.
                </li>

                <li>
                    Report immediately if lost.
                </li>

            </ul>

        </div>


        <!-- =================================================
             BACK FOOTER
        ================================================= -->

        <div class="back-footer">

            <b>
                Pawan Jha Mathematics Classes
            </b>

            <p>
                Sukhpur, Supaul (Bihar)
            </p>

            <p>
                www.shivamonline.gt.tc
            </p>

        </div>


    </div>


</div>


</div>



<!-- =====================================================
     PRINT
===================================================== -->

<div class="print">

    <button onclick="window.print()">

        <i class="fa-solid fa-print"></i>

        Print ID Card

    </button>


    <a href="index.php">

        Back

    </a>

</div>


</body>

</html>