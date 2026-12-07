<?php

error_reporting(E_ALL);
ini_set('display_errors', '1');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Kolkata');

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../../login.php");
    exit;
}

require_once "../../../config.php";

function h($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function money($value)
{
    return '₹' . number_format(
        (float)$value,
        2
    );
}

/*
|--------------------------------------------------------------------------
| CONFIRM ONLY
|--------------------------------------------------------------------------
*/
if (
    $_SERVER['REQUEST_METHOD'] !== 'POST' ||
    empty($_POST['confirm_import'])
) {
    header("Location: index.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| VERIFIED PREVIEW SESSION
|--------------------------------------------------------------------------
*/
$sessionImport = $_SESSION['fee_import'] ?? [];

if (
    empty($sessionImport['ready']) ||
    empty($sessionImport['student_id']) ||
    empty($sessionImport['transactions'])
) {
    die("Verified preview नहीं मिला। PDF को फिर से upload करें।");
}

$studentId =
    (int)$sessionImport['student_id'];

$transactions =
    $sessionImport['transactions'];

$originalName =
    $sessionImport['original_name'] ?? 'OkCredit PDF';

$filePath =
    $sessionImport['file_path'] ?? '';

if (
    $studentId <= 0 ||
    empty($transactions)
) {
    die("Invalid import data.");
}

/*
|--------------------------------------------------------------------------
| STUDENT
|--------------------------------------------------------------------------
*/
$stmt = $conn->prepare("
    SELECT *
    FROM students
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$studentId]);

$student =
    $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    die("Student not found.");
}

/*
|--------------------------------------------------------------------------
| PDF FINGERPRINT
|--------------------------------------------------------------------------
|
| Same PDF can never be imported twice for the same student.
| No extra DB column required.
|--------------------------------------------------------------------------
*/
$pdfHash = '';

if (
    $filePath !== '' &&
    is_file($filePath)
) {
    $pdfHash =
        hash_file(
            'sha256',
            $filePath
        );
}

if ($pdfHash === '') {
    $pdfHash =
        hash(
            'sha256',
            $originalName .
            '|' .
            $studentId .
            '|' .
            json_encode(
                $transactions
            )
        );
}

$sourcePrefix =
    'OkCredit Import [' .
    $pdfHash .
    ']';

/*
|--------------------------------------------------------------------------
| CLEAN / SORT TRANSACTIONS
|--------------------------------------------------------------------------
*/
$clean = [];

foreach ($transactions as $t) {

    $date =
        trim(
            (string)($t['date'] ?? '')
        );

    $type =
        trim(
            (string)($t['type'] ?? '')
        );

    $amount =
        (float)($t['amount'] ?? 0);

    $notes =
        trim(
            (string)($t['notes'] ?? '')
        );

    if (
        !preg_match(
            '/^\d{4}-\d{2}-\d{2}$/',
            $date
        )
    ) {
        continue;
    }

    if (
        !in_array(
            $type,
            ['credit', 'payment'],
            true
        )
    ) {
        continue;
    }

    if ($amount <= 0) {
        continue;
    }

    $clean[] = [
        'date' => $date,
        'type' => $type,
        'amount' => round($amount, 2),
        'notes' => $notes
    ];
}

if (empty($clean)) {
    die("No valid transactions found.");
}

/*
|--------------------------------------------------------------------------
| OLDEST FIRST
|--------------------------------------------------------------------------
*/
usort(
    $clean,
    function ($a, $b) {

        $cmp =
            strcmp(
                $a['date'],
                $b['date']
            );

        if ($cmp !== 0) {
            return $cmp;
        }

        if (
            $a['type'] ===
            $b['type']
        ) {
            return 0;
        }

        return
            $a['type'] === 'credit'
            ? -1
            : 1;
    }
);

/*
|--------------------------------------------------------------------------
| ATOMIC IMPORT
|--------------------------------------------------------------------------
*/
try {

    $conn->beginTransaction();

    /*
    |--------------------------------------------------------------------------
    | Check if exactly this PDF was already imported.
    |--------------------------------------------------------------------------
    */
    $alreadyStmt = $conn->prepare("
        SELECT id
        FROM fees
        WHERE student_id = ?
          AND is_deleted = 0
          AND status = 'Active'
          AND remarks LIKE ?
        LIMIT 1
    ");

    $alreadyStmt->execute([
        $studentId,
        $sourcePrefix . '%'
    ]);

    if ($alreadyStmt->fetch(PDO::FETCH_ASSOC)) {

        throw new Exception(
            "यह PDF इस student में पहले ही import हो चुकी है।"
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Insert Fee
    |--------------------------------------------------------------------------
    */
    $insertFee = $conn->prepare("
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
            balance_after,
            advance_after,
            discount,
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
            0,
            0,
            NULL,
            NULL,
            ?,
            'Active',
            0,
            ?
        )
    ");

    /*
    |--------------------------------------------------------------------------
    | Insert Payment
    |--------------------------------------------------------------------------
    */
    $insertPayment = $conn->prepare("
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
            balance_after,
            advance_after,
            discount,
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
            'payment',
            ?,
            ?,
            ?,
            ?,
            0,
            ?,
            0,
            0,
            0,
            ?,
            ?,
            ?,
            'Active',
            0,
            ?
        )
    ");

    $createdBy =
        (int)$_SESSION['admin_id'];

    $insertedCredit = 0.00;
    $insertedPayment = 0.00;
    $insertedCount = 0;

    /*
    |--------------------------------------------------------------------------
    | Insert each transaction
    |--------------------------------------------------------------------------
    */
    foreach ($clean as $t) {

        $entryDate =
            $t['date'];

        $entryTime =
            '00:00:00';

        $remark =
            $sourcePrefix .
            ' | ' .
            (
                $t['notes'] !== ''
                ? $t['notes']
                : 'PDF Transaction'
            );

        if (
            $t['type'] === 'credit'
        ) {

            $insertFee->execute([

                $studentId,

                $entryDate,

                $entryTime,

                $t['amount'],

                $remark,

                $createdBy

            ]);

            $insertedCredit +=
                $t['amount'];

        } else {

            /*
            |--------------------------------------------------------------------------
            | Imported Payment
            |--------------------------------------------------------------------------
            |
            | No notification.
            | Payment mode explicitly marked Imported.
            |--------------------------------------------------------------------------
            */

            $receiptNo =
                'OKC' .
                date(
                    'YmdHis',
                    strtotime(
                        $entryDate .
                        ' ' .
                        $entryTime
                    )
                ) .
                random_int(
                    100,
                    999
                );

            $insertPayment->execute([

                $studentId,

                $entryDate,

                $entryTime,

                $entryDate,

                $entryTime,

                $t['amount'],

                'Imported',

                $receiptNo,

                $remark,

                $createdBy

            ]);

            $insertedPayment +=
                $t['amount'];
        }

        $insertedCount++;
    }

    /*
    |--------------------------------------------------------------------------
    | REBUILD ENTIRE STUDENT LEDGER
    |--------------------------------------------------------------------------
    |
    | Exactly same chronological principle as ledger.php:
    | date -> time -> id.
    |--------------------------------------------------------------------------
    */
    $allStmt = $conn->prepare("
        SELECT
            id,
            transaction_type,
            entry_date,
            entry_time,
            payment_date,
            payment_time,
            amount,
            paid_amount,
            discount,
            status,
            is_deleted
        FROM fees
        WHERE student_id = ?
        ORDER BY
            COALESCE(
                NULLIF(
                    CASE
                        WHEN transaction_type = 'payment'
                        THEN payment_date
                        ELSE entry_date
                    END,
                    '0000-00-00'
                ),
                entry_date,
                DATE(created_at)
            ) ASC,

            COALESCE(
                NULLIF(
                    CASE
                        WHEN transaction_type = 'payment'
                        THEN payment_time
                        ELSE entry_time
                    END,
                    '00:00:00'
                ),
                entry_time,
                TIME(created_at)
            ) ASC,

            id ASC
    ");

    $allStmt->execute([
        $studentId
    ]);

    $rows =
        $allStmt->fetchAll(
            PDO::FETCH_ASSOC
        );

    $updateBalance = $conn->prepare("
        UPDATE fees
        SET
            balance_after = ?,
            advance_after = ?
        WHERE id = ?
        LIMIT 1
    ");

    $runningDue = 0.00;
    $runningAdvance = 0.00;

    foreach ($rows as $row) {

        /*
        |--------------------------------------------------------------------------
        | Cancelled / deleted
        |--------------------------------------------------------------------------
        */
        if (
            ($row['status'] ?? 'Active')
            ===
            'Cancelled'
            ||
            (int)($row['is_deleted'] ?? 0)
            === 1
        ) {

            $updateBalance->execute([
                round(
                    max(0, $runningDue),
                    2
                ),
                round(
                    max(0, $runningAdvance),
                    2
                ),
                (int)$row['id']
            ]);

            continue;
        }

        $type =
            strtolower(
                trim(
                    (string)$row['transaction_type']
                )
            );

        $feeAmount =
            max(
                0,
                (float)(
                    $row['amount'] ?? 0
                )
            );

        $paidAmount =
            max(
                0,
                (float)(
                    $row['paid_amount'] ?? 0
                )
            );

        $discount =
            max(
                0,
                (float)(
                    $row['discount'] ?? 0
                )
            );

        /*
        |--------------------------------------------------------------------------
        | FEE
        |--------------------------------------------------------------------------
        */
        if (
            $type === 'fee'
        ) {

            $advanceUsed =
                min(
                    $runningAdvance,
                    $feeAmount
                );

            $runningAdvance -=
                $advanceUsed;

            $runningDue +=
                $feeAmount -
                $advanceUsed;

            /*
            | Fee discount reduces due.
            */
            $discountUsed =
                min(
                    $discount,
                    $runningDue
                );

            $runningDue -=
                $discountUsed;

            /*
            | Some fee rows may contain paid_amount.
            */
            if (
                $paidAmount > 0
            ) {

                $paymentUsed =
                    min(
                        $paidAmount,
                        $runningDue
                    );

                $runningDue -=
                    $paymentUsed;

                $runningAdvance +=
                    max(
                        0,
                        $paidAmount -
                        $paymentUsed
                    );
            }
        }

        /*
        |--------------------------------------------------------------------------
        | PAYMENT
        |--------------------------------------------------------------------------
        */
        elseif (
            $type === 'payment'
        ) {

            /*
            | Payment discount reduces due.
            */
            $discountUsed =
                min(
                    $discount,
                    $runningDue
                );

            $runningDue -=
                $discountUsed;

            $paymentUsed =
                min(
                    $paidAmount,
                    $runningDue
                );

            $runningDue -=
                $paymentUsed;

            /*
            | Extra payment = advance.
            */
            $runningAdvance +=
                max(
                    0,
                    $paidAmount -
                    $paymentUsed
                );
        }

        /*
        |--------------------------------------------------------------------------
        | Save fresh running figures
        |--------------------------------------------------------------------------
        */
        $updateBalance->execute([
            round(
                max(0, $runningDue),
                2
            ),
            round(
                max(0, $runningAdvance),
                2
            ),
            (int)$row['id']
        ]);
    }

    if (
        $insertedCount <= 0
    ) {
        throw new Exception(
            "कोई नई transaction insert नहीं हुई।"
        );
    }

    /*
    |--------------------------------------------------------------------------
    | COMMIT
    |--------------------------------------------------------------------------
    */
    $conn->commit();

    /*
    |--------------------------------------------------------------------------
    | Remove temporary PDF.
    |--------------------------------------------------------------------------
    */
    if (
        $filePath !== '' &&
        is_file($filePath)
    ) {
        @unlink($filePath);
    }

    /*
    |--------------------------------------------------------------------------
    | Clear import session
    |--------------------------------------------------------------------------
    */
    unset(
        $_SESSION['fee_import']
    );

} catch (Throwable $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    die(
        '<div style="
            max-width:760px;
            margin:50px auto;
            padding:28px;
            background:#fff;
            border:1px solid #fecaca;
            border-radius:20px;
            font-family:Arial,sans-serif;
            color:#991b1b;
        ">
            <h2>Import Failed</h2>
            <p>
                कोई partial import नहीं रखा गया।
                Database transaction rollback कर दी गई है।
            </p>

            <pre style="
                padding:14px;
                background:#fef2f2;
                border-radius:12px;
                white-space:pre-wrap;
            ">' .
            h($e->getMessage()) .
            '</pre>

            <a
                href="index.php"
                style="
                    display:inline-block;
                    margin-top:10px;
                    padding:12px 18px;
                    border-radius:12px;
                    background:#2563eb;
                    color:#fff;
                    text-decoration:none;
                    font-weight:800;
                "
            >
                वापस जाएँ
            </a>
        </div>'
    );
}

?>
<!doctype html>
<html lang="hi">
<head>

<meta charset="utf-8">

<meta
    name="viewport"
    content="width=device-width,initial-scale=1"
>

<title>
    Import Complete
</title>

<style>

*{
    box-sizing:border-box;
}

body{
    margin:0;
    background:#f4f7fb;
    color:#172033;
    font-family:Arial,sans-serif;
}

.box{
    max-width:760px;
    margin:50px auto;
    padding:30px;
    background:#fff;
    border-radius:25px;
    box-shadow:0 15px 45px rgba(0,0,0,.08);
    text-align:center;
}

.icon{
    width:78px;
    height:78px;
    margin:0 auto 18px;
    border-radius:24px;
    display:grid;
    place-items:center;
    background:#dcfce7;
    color:#15803d;
    font-size:38px;
    font-weight:900;
}

h2{
    margin:0;
    font-size:25px;
}

.sub{
    margin:7px 0 22px;
    color:#64748b;
    font-size:13px;
}

.grid{
    display:grid;
    grid-template-columns:repeat(3,1fr);
    gap:10px;
}

.stat{
    padding:15px;
    border-radius:16px;
    background:#f8fafc;
}

.label{
    color:#64748b;
    font-size:10px;
    font-weight:900;
}

.value{
    margin-top:5px;
    font-size:19px;
    font-weight:900;
}

.note{
    margin-top:15px;
    padding:14px;
    border-radius:15px;
    background:#eff6ff;
    color:#1e40af;
    font-size:12px;
    line-height:1.7;
}

.btn{
    display:inline-block;
    margin-top:18px;
    padding:13px 20px;
    border-radius:13px;
    background:#2563eb;
    color:#fff;
    text-decoration:none;
    font-size:13px;
    font-weight:900;
}

@media(max-width:650px){

    .box{
        margin:20px 10px;
        padding:22px;
    }

    .grid{
        grid-template-columns:1fr;
    }

}

</style>

</head>

<body>

<div class="box">

    <div class="icon">
        ✓
    </div>

    <h2>
        Fee Import Complete
    </h2>

    <div class="sub">

        OkCredit PDF successfully
        <strong>
            <?=h($student['student_name'])?>
        </strong>
        के account में import हो गई।

    </div>

    <div class="grid">

        <div class="stat">

            <div class="label">
                ADD FEES / CREDIT
            </div>

            <div class="value">
                <?=money($insertedCredit)?>
            </div>

        </div>

        <div class="stat">

            <div class="label">
                RECEIVED / PAYMENT
            </div>

            <div class="value">
                <?=money($insertedPayment)?>
            </div>

        </div>

        <div class="stat">

            <div class="label">
                TRANSACTIONS
            </div>

            <div class="value">
                <?=number_format($insertedCount)?>
            </div>

        </div>

    </div>

    <div class="note">

        <strong>
            Final Due:
        </strong>
        <?=money($runningDue)?>

        &nbsp; | &nbsp;

        <strong>
            Advance:
        </strong>
        <?=money($runningAdvance)?>

        <br>

        Notification नहीं भेजी गई।

        <br>

        Import केवल इसी selected student के account में हुआ।

    </div>

    <a
    href="/admin/fees/fees_import/index.php"
    class="btn"
>
    Fee PDF Import
</a>
</div>

</body>

</html>
