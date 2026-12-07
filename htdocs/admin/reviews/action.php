<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


/* =========================================================
   ADMIN LOGIN CHECK
   ========================================================= */

if (!isset($_SESSION['admin_id'])) {

    header("Location: ../login.php");
    exit;

}


require_once __DIR__ . "/../../config.php";


/* =========================================================
   GET ACTION + ID
   ========================================================= */

$action = $_GET['action'] ?? '';

$id = (int)(
    $_GET['id'] ?? 0
);


$allowedActions = [
    'approve',
    'reject',
    'delete'
];


if (
    $id <= 0 ||
    !in_array(
        $action,
        $allowedActions,
        true
    )
) {

    header("Location: index.php");
    exit;

}


/* =========================================================
   FIND REVIEW
   ========================================================= */

$stmt = $conn->prepare("
    SELECT
        id,
        photo,
        status
    FROM reviews
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([
    $id
]);


$review =
    $stmt->fetch(
        PDO::FETCH_ASSOC
    );


if (!$review) {

    header(
        "Location: index.php?error=not_found"
    );

    exit;

}


/* =========================================================
   APPROVE
   ========================================================= */

if ($action === 'approve') {

    $stmt = $conn->prepare("
        UPDATE reviews

        SET
            status = 'approved',
            approved_at = NOW()

        WHERE id = ?
    ");

    $stmt->execute([
        $id
    ]);


    header(
        "Location: index.php?success=approved"
    );

    exit;

}


/* =========================================================
   REJECT
   ========================================================= */

if ($action === 'reject') {

    $stmt = $conn->prepare("
        UPDATE reviews

        SET
            status = 'rejected',
            approved_at = NULL

        WHERE id = ?
    ");

    $stmt->execute([
        $id
    ]);


    header(
        "Location: index.php?success=rejected"
    );

    exit;

}


/* =========================================================
   DELETE
   ========================================================= */

if ($action === 'delete') {


    /*
     * Delete uploaded photo also.
     */

    $photo =
        trim(
            (string)(
                $review['photo']
                ?? ''
            )
        );


    if (
        $photo !== '' &&
        strpos(
            $photo,
            'http://'
        ) !== 0 &&
        strpos(
            $photo,
            'https://'
        ) !== 0
    ) {

        $photoFile =
            dirname(
                __DIR__,
                2
            )
            . "/"
            . ltrim(
                $photo,
                "/"
            );


        if (
            is_file(
                $photoFile
            )
        ) {

            @unlink(
                $photoFile
            );

        }

    }


    /*
     * Delete review
     */

    $stmt = $conn->prepare("
        DELETE FROM reviews
        WHERE id = ?
    ");

    $stmt->execute([
        $id
    ]);


    header(
        "Location: index.php?success=deleted"
    );

    exit;

}


/* =========================================================
   FALLBACK
   ========================================================= */

header("Location: index.php");

exit;