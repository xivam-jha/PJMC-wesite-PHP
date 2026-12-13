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

$returnStudentId = isset($_GET['return_id']) ? (int)$_GET['return_id'] : 0;

/* =========================================================
   ADMIN PASSWORD SECURITY
   GET: verified admin may open this payment edit form.
   POST: the same one-time authorization is consumed here,
         so submitting the form is not blocked by the GET check.
========================================================= */

$paymentIdForSecurity = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    if (
        !isset($_SESSION['security_verified']) ||
        $_SESSION['security_verified'] !== true
    ) {
        $_SESSION['error'] = "Admin Password Verification Required.";
        header("Location: ledger.php?id=" . ($returnStudentId > 0 ? $returnStudentId : $paymentIdForSecurity));
        exit;
    }

    if (
        !isset($_SESSION['security_verified_time']) ||
        time() - $_SESSION['security_verified_time'] > 300
    ) {
        unset($_SESSION['security_verified'], $_SESSION['security_verified_time']);
        $_SESSION['error'] = "Security Session Expired.";
        header("Location: ledger.php?id=" . ($returnStudentId > 0 ? $returnStudentId : $paymentIdForSecurity));
        exit;
    }

    /*
     * Authorize this exact payment for the form submission.
     * Do NOT consume it yet; the POST below will consume it.
     */
    $_SESSION['payment_edit_authorized_id'] = $paymentIdForSecurity;
    $_SESSION['payment_edit_authorized_time'] = time();

    unset($_SESSION['security_verified'], $_SESSION['security_verified_time']);

} else {

    /* POST must match the exact payment that was verified. */
    $authorizedId = (int)($_SESSION['payment_edit_authorized_id'] ?? 0);
    $authorizedTime = (int)($_SESSION['payment_edit_authorized_time'] ?? 0);

    if (
        $paymentIdForSecurity <= 0 ||
        $authorizedId !== $paymentIdForSecurity ||
        $authorizedTime <= 0 ||
        time() - $authorizedTime > 300
    ) {
        unset($_SESSION['payment_edit_authorized_id'], $_SESSION['payment_edit_authorized_time']);
        $_SESSION['error'] = "Admin Password Verification Required.";
        header("Location: ledger.php?id=" . ($returnStudentId > 0 ? $returnStudentId : $paymentIdForSecurity));
        exit;
    }

    /* One-time authorization consumed only now, after the POST passes the check. */
    unset($_SESSION['payment_edit_authorized_id'], $_SESSION['payment_edit_authorized_time']);
}




function h($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function backToLedger($studentId, $error = '') {
    if ($error !== '') {
        $_SESSION['error'] = $error;
    }

    header("Location: ledger.php?id=" . (int)$studentId);
    exit;
}

/*
|--------------------------------------------------------------------------
| PAYMENT ID
|--------------------------------------------------------------------------
*/
$paymentId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($paymentId <= 0) {
    die("Invalid Payment ID.");
}


/*
|--------------------------------------------------------------------------
| LOAD PAYMENT
|--------------------------------------------------------------------------
*/
try {

    $stmt = $conn->prepare("
        SELECT *
        FROM fees
        WHERE id = ?
          AND transaction_type = 'payment'
          AND is_deleted = 0
          AND status = 'Active'
        LIMIT 1
    ");

    $stmt->execute([$paymentId]);

    $payment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$payment) {
        die("Payment Not Found.");
    }

    $paymentStudentId = (int)$payment['student_id'];

/*
 * Payment का असली student_id ही edit/calculation के लिए authoritative है।
 * return_id सिर्फ सफल update के बाद Ledger पर वापस जाने के लिए है।
 */
$studentId = $paymentStudentId;


    /*
     * Student name
     */
    $studentStmt = $conn->prepare("
        SELECT student_name
        FROM students
        WHERE id = ?
        LIMIT 1
    ");

    $studentStmt->execute([$studentId]);

    $student = $studentStmt->fetch(PDO::FETCH_ASSOC);

    if (!$student) {
        die("Student Not Found.");
    }


    /*
    |--------------------------------------------------------------------------
    | FORM SUBMIT
    |--------------------------------------------------------------------------
    */
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        /*
         * Amount
         */
        $paidAmount = isset($_POST['paid_amount'])
            ? (float)$_POST['paid_amount']
            : 0;

        /*
         * Discount
         */
        $discount = isset($_POST['discount'])
            ? (float)$_POST['discount']
            : 0;

        /*
         * Payment Date
         */
        $paymentDate = trim(
            $_POST['payment_date'] ?? ''
        );

        /*
         * Payment Mode
         */
        $paymentMode = trim(
            $_POST['payment_mode'] ?? 'Cash'
        );

        /*
         * Remarks
         */
        $remarks = trim(
            $_POST['remarks'] ?? ''
        );


        /*
         * Validation
         */
        if ($paidAmount <= 0) {
            backToLedger(
                $studentId,
                "Payment amount ₹0 से अधिक होना चाहिए।"
            );
        }

        if ($discount < 0) {
            backToLedger(
                $studentId,
                "Discount गलत है।"
            );
        }

        if ($paymentDate === '') {
            backToLedger(
                $studentId,
                "Payment Date चुनें।"
            );
        }

        /*
         * DD/MM/YY या YYYY-MM-DD दोनों स्वीकार करें।
         */
        if (preg_match('/^\d{2}\/\d{2}\/\d{2}$/', $paymentDate)) {

            $parts = explode('/', $paymentDate);

            $paymentDate =
                '20' . $parts[2] . '-' .
                $parts[1] . '-' .
                $parts[0];

        }

        $dateObj = DateTime::createFromFormat(
            'Y-m-d',
            $paymentDate
        );

        if (
            !$dateObj ||
            $dateObj->format('Y-m-d') !== $paymentDate
        ) {
            backToLedger(
                $studentId,
                "Payment Date सही नहीं है।"
            );
        }


        /*
        |--------------------------------------------------------------------------
        | UPDATE PAYMENT
        |--------------------------------------------------------------------------
        |
        | Original payment record ही update होगा।
        | नया transaction नहीं बनेगा।
        |--------------------------------------------------------------------------
        */

        $conn->beginTransaction();

        /*
         * Current record को lock करें।
         */
        $lock = $conn->prepare("
            SELECT *
            FROM fees
            WHERE id = ?
              AND transaction_type = 'payment'
              AND is_deleted = 0
              AND status = 'Active'
            LIMIT 1
            FOR UPDATE
        ");

        $lock->execute([$paymentId]);

        $current = $lock->fetch(PDO::FETCH_ASSOC);

        if (!$current) {
            throw new Exception(
                "Payment अब उपलब्ध नहीं है।"
            );
        }


        /*
         * Payment time existing रहेगा।
         * अगर खाली है तो अभी का time।
         */
        $paymentTime =
            !empty($current['payment_time'])
            ? $current['payment_time']
            : date('H:i:s');


        /*
         * EDITED timestamp
         */
        $now = date('Y-m-d H:i:s');

        $adminId =
            (int)$_SESSION['admin_id'];


        /*
         * Update query
         *
         * IMPORTANT:
         * Fee Type / Month / Year को touch नहीं किया जा रहा।
         */
        $update = $conn->prepare("
            UPDATE fees
            SET
                paid_amount = ?,
                discount = ?,
                payment_date = ?,
                payment_time = ?,
                payment_mode = ?,
                remarks = ?,
                edited_at = ?,
                updated_at = NOW(),
                updated_by = ?
            WHERE id = ?
              AND transaction_type = 'payment'
              AND is_deleted = 0
              AND status = 'Active'
        ");

        $update->execute([
            round($paidAmount, 2),
            round($discount, 2),
            $paymentDate,
            $paymentTime,
            $paymentMode !== '' ? $paymentMode : 'Cash',
            $remarks !== '' ? $remarks : null,
            $now,
            $adminId,
            $paymentId
        ]);


        if ($update->rowCount() !== 1) {

            /*
             * अगर values बिल्कुल same थीं तो MySQL rowCount 0 दे सकता है।
             * इसलिए edited_at check करें।
             */
            $checkEdited = $conn->prepare("
                SELECT edited_at
                FROM fees
                WHERE id = ?
                LIMIT 1
            ");

            $checkEdited->execute([$paymentId]);

            $editedCheck =
                $checkEdited->fetch(PDO::FETCH_ASSOC);

            if (
                empty($editedCheck['edited_at'])
            ) {
                throw new Exception(
                    "Payment update failed. Please try again."
                );
            }
        }


        /*
        |--------------------------------------------------------------------------
        | RECALCULATE LEDGER
        |--------------------------------------------------------------------------
        |
        | सभी Active/non-deleted transactions chronological order में।
        |
        | Fee:
        |     Due बढ़ेगा
        |
        | Payment:
        |     Discount → Due कम
        |     Payment  → Due कम
        |     Extra     → Advance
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

        $txStmt->execute([$paymentStudentId]);

        $transactions =
            $txStmt->fetchAll(PDO::FETCH_ASSOC);


        $due = 0.00;
        $advance = 0.00;


        /*
         * balance_after / advance_after columns
         */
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

            $type =
                $tx['transaction_type'] ?? '';


            /*
             * FEE
             */
            if ($type === 'fee') {

                $feeAmount =
                    max(
                        0,
                        (float)($tx['amount'] ?? 0)
                    );

                /*
                 * पहले Advance से Fee adjust।
                 */
                $advanceUsed =
                    min(
                        $advance,
                        $feeAmount
                    );

                $advance -=
                    $advanceUsed;

                $due +=
                    ($feeAmount - $advanceUsed);
            }


            /*
             * PAYMENT
             */
            elseif ($type === 'payment') {

                $paymentAmount =
                    max(
                        0,
                        (float)($tx['paid_amount'] ?? 0)
                    );

                $discountAmount =
                    max(
                        0,
                        (float)($tx['discount'] ?? 0)
                    );


                /*
                 * Discount केवल Due कम करेगा।
                 */
                $discountUsed =
                    min(
                        $discountAmount,
                        $due
                    );

                $due -=
                    $discountUsed;


                /*
                 * Payment पहले Due कम करेगा।
                 */
                $paymentUsed =
                    min(
                        $paymentAmount,
                        $due
                    );

                $due -=
                    $paymentUsed;


                /*
                 * Extra payment = Advance
                 */
                $extra =
                    max(
                        0,
                        $paymentAmount -
                        $paymentUsed
                    );

                $advance +=
                    $extra;
            }


            /*
             * Save running balance
             */
            $balanceUpdate->execute([
                round(max(0, $due), 2),
                round(max(0, $advance), 2),
                (int)$tx['id']
            ]);
        }


        $conn->commit();


        $_SESSION['success'] =
            "Payment Updated Successfully.";

        header(
            "Location: ledger.php?id=" .
            $studentId
        );

        exit;
    }


} catch (Throwable $e) {

    if (
        isset($conn) &&
        $conn->inTransaction()
    ) {
        $conn->rollBack();
    }

    $errorMessage =
        $e->getMessage();
}


/*
|--------------------------------------------------------------------------
| DISPLAY VALUES
|--------------------------------------------------------------------------
*/

$paidAmountValue =
    (float)($payment['paid_amount'] ?? 0);

$discountValue =
    (float)($payment['discount'] ?? 0);

$paymentDateValue =
    $payment['payment_date']
    ?? $payment['entry_date']
    ?? date('Y-m-d');

$paymentModeValue =
    $payment['payment_mode']
    ?? 'Cash';

$remarksValue =
    $payment['remarks']
    ?? '';

?>
<!doctype html>
<html lang="hi">

<head>

<meta charset="utf-8">

<meta
    name="viewport"
    content="
        width=device-width,
        initial-scale=1,
        maximum-scale=1
    "
>

<title>
    Edit Payment • <?php
    echo h(
        $student['student_name']
    );
    ?>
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

    background:
        linear-gradient(
            145deg,
            #eef4ff,
            #f8fafc
        );

    font-family:
        Arial,
        "Noto Sans Devanagari",
        sans-serif;

    color:#172033;
}

.page{

    width:
        min(620px,100%);

    min-height:100vh;

    margin:auto;

    padding-bottom:30px;
}

.header{

    padding:
        18px
        15px
        22px;

    color:#fff;

    background:
        linear-gradient(
            145deg,
            #2563eb,
            #4338ca
        );

    border-radius:
        0
        0
        28px
        28px;

    box-shadow:
        0 14px 32px
        rgba(37,99,235,.22);
}

.top{

    display:flex;

    align-items:center;

    gap:10px;
}

.back{

    width:42px;
    height:42px;

    display:grid;

    place-items:center;

    color:#fff;

    text-decoration:none;

    border-radius:13px;

    background:
        rgba(255,255,255,.15);

    border:
        1px solid
        rgba(255,255,255,.22);
}

.header-title{

    flex:1;
}

.header-title b{

    display:block;

    font-size:18px;

    font-weight:900;
}

.header-title small{

    opacity:.82;

    font-size:11px;
}

.student-name{

    margin-top:20px;

    font-size:21px;

    font-weight:950;
}

.student-sub{

    margin-top:3px;

    font-size:11px;

    opacity:.82;
}

.form-card{

    margin:
        18px
        12px
        0;

    padding:18px;

    border-radius:22px;

    background:
        rgba(255,255,255,.94);

    border:
        1px solid #e3e9f1;

    box-shadow:
        0 12px 30px
        rgba(15,23,42,.08);
}

.field{

    margin-bottom:15px;
}

.field:last-child{

    margin-bottom:0;
}

label{

    display:block;

    margin-bottom:7px;

    color:#475569;

    font-size:11px;

    font-weight:900;
}

input,
select,
textarea{

    width:100%;

    border:
        1px solid #dbe3ec;

    border-radius:13px;

    outline:none;

    background:#fff;

    color:#172033;

    font-size:14px;

    padding:
        12px
        13px;
}

input:focus,
select:focus,
textarea:focus{

    border-color:#6380ff;

    box-shadow:
        0 0 0 4px
        rgba(37,99,235,.09);
}

textarea{

    min-height:95px;

    resize:vertical;
}

.row-2{

    display:grid;

    grid-template-columns:
        1fr 1fr;

    gap:10px;
}

.amount-input{

    font-size:19px;

    font-weight:900;

    color:#15803d;
}

.discount-input{

    color:#7c3aed;

    font-weight:850;
}

.notice{

    margin-bottom:16px;

    padding:11px 12px;

    border-radius:13px;

    background:#eff6ff;

    border:
        1px solid #bfdbfe;

    color:#1d4ed8;

    font-size:11px;

    line-height:1.55;
}

.error{

    margin-bottom:15px;

    padding:11px 12px;

    border-radius:13px;

    background:#fff1f2;

    border:
        1px solid #fecdd3;

    color:#be123c;

    font-size:11px;

    font-weight:800;
}

.save-btn{

    width:100%;

    min-height:54px;

    margin-top:18px;

    border:0;

    border-radius:16px;

    color:#fff;

    background:
        linear-gradient(
            145deg,
            #16a34a,
            #15803d
        );

    font-size:15px;

    font-weight:950;

    box-shadow:
        0 10px 22px
        rgba(22,163,74,.22);
}

.save-btn:active{

    transform:
        scale(.98);
}

.cancel-btn{

    width:100%;

    min-height:48px;

    margin-top:9px;

    display:flex;

    align-items:center;

    justify-content:center;

    color:#475569;

    background:#f1f5f9;

    border:
        1px solid #dbe3ec;

    border-radius:14px;

    text-decoration:none;

    font-size:13px;

    font-weight:850;
}

.help{

    margin-top:12px;

    color:#94a3b8;

    text-align:center;

    font-size:10px;

}

@media(max-width:430px){

    .form-card{

        margin-left:8px;

        margin-right:8px;

        padding:15px;
    }

    .row-2{

        grid-template-columns:1fr;
    }
}

</style>

</head>

<body>

<div class="page">

    <div class="header">

        <div class="top">

            <a
                href="ledger.php?id=<?php echo (int)($returnStudentId > 0 ? $returnStudentId : $paymentStudentId); ?>"
                class="back"
            >
                <i class="fa-solid fa-arrow-left"></i>
            </a>

            <div class="header-title">

                <b>
                    Edit Payment
                </b>

                <small>
                    Payment details update करें
                </small>

            </div>

        </div>

        <div class="student-name">

            <?php
            echo h(
                $student['student_name']
            );
            ?>

        </div>

        <div class="student-sub">

            Payment ID:
            #<?php echo $paymentId; ?>

        </div>

    </div>


    <div class="form-card">

        <?php if (!empty($errorMessage)): ?>

            <div class="error">
                <?php
                echo h(
                    $errorMessage
                );
                ?>
            </div>

        <?php endif; ?>


        <div class="notice">

            <i class="fa-solid fa-circle-info"></i>

            Payment edit करने पर
            <b>Due / Advance</b>
            फिर से calculate होगा।
            यह नया payment नहीं बनाएगा,
            इसी payment record को update करेगा।

        </div>


        <form
            method="POST"
            autocomplete="off"
        >
            <input type="hidden"
                   name="return_id"
                   value="<?php echo (int)$returnStudentId; ?>">


            <div class="field">

                <label>
                    Payment Amount
                </label>

                <input
                    type="number"
                    name="paid_amount"
                    class="amount-input"
                    step="0.01"
                    min="0.01"
                    value="<?php
                        echo h(
                            number_format(
                                $paidAmountValue,
                                2,
                                '.',
                                ''
                            )
                        );
                    ?>"
                    required
                >

            </div>


            <div class="field">

                <label>
                    Discount
                </label>

                <input
                    type="number"
                    name="discount"
                    class="discount-input"
                    step="0.01"
                    min="0"
                    value="<?php
                        echo h(
                            number_format(
                                $discountValue,
                                2,
                                '.',
                                ''
                            )
                        );
                    ?>"
                >

            </div>


            <div class="field">

                <label>
                    Payment Date
                </label>

                <input
                    type="date"
                    name="payment_date"
                    value="<?php
                        echo h(
                            $paymentDateValue
                        );
                    ?>"
                    required
                >

            </div>


            <div class="field">

                <label>
                    Payment Mode
                </label>

                <select
                    name="payment_mode"
                >

                    <?php

                    $modes = [
                        'Cash',
                        'UPI',
                        'Bank Transfer',
                        'Card',
                        'Cheque',
                        'Other'
                    ];

                    foreach (
                        $modes
                        as $mode
                    ):

                    ?>

                        <option
                            value="<?php echo h($mode); ?>"
                            <?php
                            echo
                                strcasecmp(
                                    $paymentModeValue,
                                    $mode
                                ) === 0
                                ? 'selected'
                                : '';
                            ?>
                        >
                            <?php
                            echo h($mode);
                            ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <div class="field">

                <label>
                    Remarks
                </label>

                <textarea
                    name="remarks"
                    placeholder="Payment के बारे में remark..."
                ><?php
                    echo h(
                        $remarksValue
                    );
                ?></textarea>

            </div>


            <button
                type="submit"
                class="save-btn"
            >

                <i
                    class="fa-solid fa-floppy-disk"
                ></i>

                Update Payment

            </button>


            <a
                href="ledger.php?id=<?php echo (int)($returnStudentId > 0 ? $returnStudentId : $paymentStudentId); ?>"
                class="cancel-btn"
            >

                <i
                    class="fa-solid fa-arrow-left"
                ></i>

                &nbsp; Cancel

            </a>


            <div class="help">

                Payment update होने के बाद
                Ledger में वापस जाएगा।

            </div>

        </form>

    </div>

</div>

</body>
</html>
