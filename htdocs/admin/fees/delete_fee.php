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

require_once("../../config.php");

if (
    !isset($_SESSION['security_verified']) ||
    $_SESSION['security_verified'] !== true
) {
    $_SESSION['error'] = "Admin Password Verification Required.";
    header("Location: ledger.php?id=" . (int)($_GET['student_id'] ?? 0));
    exit;
}

if (
    !isset($_SESSION['security_verified_time']) ||
    time() - (int)$_SESSION['security_verified_time'] > 300
) {
    unset($_SESSION['security_verified'], $_SESSION['security_verified_time']);
    $_SESSION['error'] = "Security Session Expired.";
    header("Location: ledger.php?id=" . (int)($_GET['student_id'] ?? 0));
    exit;
}

unset($_SESSION['security_verified'], $_SESSION['security_verified_time']);

function goLedger($studentId, $message = '')
{
    $url = "ledger.php?id=" . (int)$studentId;

    if ($message !== '') {
        $url .= "&deleted=1";
    }

    header("Location: " . $url);
    exit;
}

/*
|--------------------------------------------------------------------------
| DELETE FEE - SOFT DELETE
|--------------------------------------------------------------------------
| Fee database से permanently delete नहीं होगी।
|
| is_deleted = 1
| deleted_at  = current time
| deleted_by  = logged-in admin
| status      = Cancelled
|
| Delete के बाद पूरे student ledger का Due/Advance फिर से calculate होगा।
|--------------------------------------------------------------------------
*/

$feeId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($feeId <= 0) {
    die("Invalid Fee ID");
}

try {

    $conn->beginTransaction();

    /*
    |--------------------------------------------------------------------------
    | Fee record lock करके निकालें
    |--------------------------------------------------------------------------
    */
    $stmt = $conn->prepare("
        SELECT
            id,
            student_id,
            transaction_type,
            is_deleted,
            status
        FROM fees
        WHERE id = ?
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->execute([$feeId]);

    $fee = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$fee) {
        throw new Exception("Fee record not found.");
    }

    if (($fee['transaction_type'] ?? '') !== 'fee') {
        throw new Exception("यह Fee transaction नहीं है.");
    }

    if ((int)($fee['is_deleted'] ?? 0) === 1) {
        throw new Exception("यह Fee पहले से deleted है.");
    }

    $studentId = (int)$fee['student_id'];

    /*
    |--------------------------------------------------------------------------
    | SOFT DELETE
    |--------------------------------------------------------------------------
    */
    $delete = $conn->prepare("
        UPDATE fees
        SET
            is_deleted = 1,
            deleted_at = NOW(),
            deleted_by = ?,
            status = 'Cancelled',
            updated_at = NOW(),
            updated_by = ?
        WHERE id = ?
          AND transaction_type = 'fee'
          AND is_deleted = 0
    ");

    $adminId = (int)$_SESSION['admin_id'];

    $delete->execute([
        $adminId,
        $adminId,
        $feeId
    ]);

    if ($delete->rowCount() !== 1) {
        throw new Exception("Fee delete नहीं हो पाई.");
    }

    /*
    |--------------------------------------------------------------------------
    | RE-CALCULATE LEDGER
    |--------------------------------------------------------------------------
    |
    | केवल Active + non-deleted transactions लिए जाएंगे।
    |
    | Fee:
    |     Due += Fee Amount
    |
    | Payment:
    |     पहले Discount Due को कम करेगा
    |     फिर Payment Due को कम करेगा
    |     Due खत्म होने के बाद extra Payment = Advance
    |
    |--------------------------------------------------------------------------
    */

    $txStmt = $conn->prepare("
        SELECT
            id,
            transaction_type,
            amount,
            paid_amount,
            discount,
            entry_date,
            entry_time,
            payment_date,
            payment_time
        FROM fees
        WHERE student_id = ?
          AND is_deleted = 0
          AND status = 'Active'
        ORDER BY
            CASE
                WHEN transaction_type = 'payment'
                    THEN COALESCE(payment_date, entry_date)
                ELSE
                    COALESCE(entry_date, payment_date)
            END ASC,

            CASE
                WHEN transaction_type = 'payment'
                    THEN COALESCE(payment_time, entry_time)
                ELSE
                    COALESCE(entry_time, payment_time)
            END ASC,

            id ASC
        FOR UPDATE
    ");

    $txStmt->execute([$studentId]);

    $transactions = $txStmt->fetchAll(PDO::FETCH_ASSOC);

    $due = 0.00;
    $advance = 0.00;

    $balanceUpdate = $conn->prepare("
        UPDATE fees
        SET
            balance_after = ?,
            advance_after = ?
        WHERE id = ?
          AND is_deleted = 0
          AND status = 'Active'
    ");

    foreach ($transactions as $tx) {

        $type = $tx['transaction_type'] ?? '';

        /*
        |--------------------------------------------------------------------------
        | FEE
        |--------------------------------------------------------------------------
        */
        if ($type === 'fee') {

            $feeAmount = max(
                0,
                (float)($tx['amount'] ?? 0)
            );

            /*
             * पहले available Advance से Fee adjust होगी।
             */
            $advanceUsed = min(
                $advance,
                $feeAmount
            );

            $advance -= $advanceUsed;

            $due += ($feeAmount - $advanceUsed);
        }

        /*
        |--------------------------------------------------------------------------
        | PAYMENT
        |--------------------------------------------------------------------------
        */
        elseif ($type === 'payment') {

            $paymentAmount = max(
                0,
                (float)($tx['paid_amount'] ?? 0)
            );

            $discount = max(
                0,
                (float)($tx['discount'] ?? 0)
            );

            /*
             * Discount केवल existing Due को कम करेगा।
             * Discount से Advance नहीं बनेगा।
             */
            $discountUsed = min(
                $discount,
                $due
            );

            $due -= $discountUsed;

            /*
             * Payment पहले Due को कम करेगा।
             */
            $paymentUsed = min(
                $paymentAmount,
                $due
            );

            $due -= $paymentUsed;

            /*
             * Due खत्म होने के बाद बचा Payment Advance बनेगा।
             */
            $extraPayment = max(
                0,
                $paymentAmount - $paymentUsed
            );

            $advance += $extraPayment;
        }

        /*
        |--------------------------------------------------------------------------
        | SAVE BALANCE
        |--------------------------------------------------------------------------
        */
        $balanceUpdate->execute([
            round(max(0, $due), 2),
            round(max(0, $advance), 2),
            (int)$tx['id']
        ]);
    }

    $conn->commit();

    goLedger($studentId, 'deleted');

} catch (Throwable $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    /*
     * Development में exact error दिखेगा।
     * बाद में चाहें तो generic message कर सकते हैं।
     */
    http_response_code(500);

    echo '<!doctype html>
<html lang="hi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Delete Fee Error</title>
<style>
body{
    margin:0;
    padding:25px;
    background:#f5f7fb;
    font-family:Arial,sans-serif;
}
.box{
    max-width:700px;
    margin:40px auto;
    background:#fff;
    padding:25px;
    border-radius:18px;
    box-shadow:0 10px 30px rgba(0,0,0,.08);
}
h2{color:#dc2626;}
pre{
    white-space:pre-wrap;
    word-break:break-word;
    background:#f8fafc;
    padding:15px;
    border-radius:12px;
}
a{
    display:inline-block;
    margin-top:15px;
    padding:12px 18px;
    background:#2563eb;
    color:#fff;
    text-decoration:none;
    border-radius:10px;
}
</style>
</head>
<body>
<div class="box">
<h2>Fee Delete Failed</h2>
<pre>' .
        htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')
        . '</pre>
<a href="javascript:history.back()">← वापस जाएँ</a>
</div>
</body>
</html>';

    exit;
}
?>
