<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_name('PJMC_STUDENT_SESSION');
session_start();
}

/*
|--------------------------------------------------------------------------
| STUDENT LOGIN
|--------------------------------------------------------------------------
*/
if (!isset($_SESSION['student_id'])) {
    header("Location: login.php");
    exit;
}

require_once("../config.php");


/*
|--------------------------------------------------------------------------
| HELPERS
|--------------------------------------------------------------------------
*/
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

function displayDate($date)
{
    if (!$date) {
        return '';
    }

    $time = strtotime($date);

    if (!$time) {
        return h($date);
    }

    return date(
        'd/m/Y',
        $time
    );
}

function displayTime($time)
{
    if (!$time) {
        return '';
    }

    $time = strtotime($time);

    if (!$time) {
        return h($time);
    }

    return date(
        'h:i A',
        $time
    );
}


/*
|--------------------------------------------------------------------------
| CURRENT STUDENT
|--------------------------------------------------------------------------
*/
$studentId = (int)$_SESSION['student_id'];

$stmt = $conn->prepare("
    SELECT *
    FROM students
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([
    $studentId
]);

$student = $stmt->fetch(
    PDO::FETCH_ASSOC
);

if (!$student) {
    session_destroy();

    header("Location: login.php");
    exit;
}


/*
|--------------------------------------------------------------------------
| ALL FEE TRANSACTIONS
|--------------------------------------------------------------------------
|
| Student को वही transaction history दिखेगी,
| लेकिन Edit/Delete actions नहीं होंगे।
|
*/
$stmt = $conn->prepare("
    SELECT *
    FROM fees
    WHERE student_id = ?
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
");

$stmt->execute([
    $studentId
]);

$transactions = $stmt->fetchAll(
    PDO::FETCH_ASSOC
);


/*
|--------------------------------------------------------------------------
| CALCULATE CURRENT LEDGER
|--------------------------------------------------------------------------
|
| Important:
| Calculation database में stored पुराने balance_after पर depend
| नहीं करता। Fee/Payment history से फिर से calculate होता है।
|
| Fee:
|     Due बढ़ेगा
|
| Payment:
|     Discount पहले Due कम करेगा
|     फिर Payment Due कम करेगा
|     Extra Payment = Advance
|
| Deleted/Cancelled:
|     Display होगा, लेकिन calculation में शामिल नहीं होगा।
|--------------------------------------------------------------------------
*/
$runningDue = 0.00;
$runningAdvance = 0.00;

$totalFee = 0.00;
$totalPayment = 0.00;
$totalDiscount = 0.00;

$calculatedTransactions = [];

foreach ($transactions as $row) {

    $type = strtolower(
        trim(
            (string)($row['transaction_type'] ?? '')
        )
    );

    $isDeleted =
        ((int)($row['is_deleted'] ?? 0) === 1);

    $isCancelled =
        (($row['status'] ?? '') === 'Cancelled');

    $inactive =
        $isDeleted ||
        $isCancelled;

    $feeAmount = 0.00;
    $paidAmount = 0.00;
    $discount = 0.00;

    $paymentUsed = 0.00;
    $discountUsed = 0.00;
    $extraPayment = 0.00;

    /*
    |--------------------------------------------------------------------------
    | FEE
    |--------------------------------------------------------------------------
    | Existing Advance will first settle the new Fee.
    | Only the remaining amount becomes Due.
    | Any payment attached to this Fee can then reduce the
    | remaining Due, and any extra becomes Advance.
    */
    if (
        $type === 'fee' &&
        !$inactive
    ) {

        $feeAmount = max(
            0,
            (float)($row['amount'] ?? 0)
        );

        $feePaidAtAdd = max(
            0,
            (float)($row['paid_amount'] ?? 0)
        );

        $feeDiscountAtAdd = max(
            0,
            (float)($row['discount'] ?? 0)
        );

        $totalFee += $feeAmount;

        /*
        |--------------------------------------------------------------------------
        | STEP 1: Apply discount to the new Fee
        |--------------------------------------------------------------------------
        */
        $discountUsed = min(
            $feeDiscountAtAdd,
            $feeAmount
        );

        $remainingFee = max(
            0,
            $feeAmount - $discountUsed
        );

        /*
        |--------------------------------------------------------------------------
        | STEP 2: Existing Advance settles the Fee first
        |--------------------------------------------------------------------------
        */
        $advanceUsedForFee = min(
            $runningAdvance,
            $remainingFee
        );

        $runningAdvance -=
            $advanceUsedForFee;

        $remainingFee = max(
            0,
            $remainingFee - $advanceUsedForFee
        );

        /*
        |--------------------------------------------------------------------------
        | STEP 3: Whatever remains becomes Due
        |--------------------------------------------------------------------------
        */
        $runningDue +=
            $remainingFee;

        /*
        |--------------------------------------------------------------------------
        | STEP 4: Legacy/Add Fee payment support
        |--------------------------------------------------------------------------
        */
        if ($feePaidAtAdd > 0) {

            $totalPayment +=
                $feePaidAtAdd;

            $totalDiscount +=
                $feeDiscountAtAdd;

            /*
            | Payment reduces the current Due.
            */
            $paymentUsed = min(
                $feePaidAtAdd,
                $runningDue
            );

            $runningDue -=
                $paymentUsed;

            /*
            | Anything above the Due becomes Advance.
            */
            $extraPayment = max(
                0,
                $feePaidAtAdd - $paymentUsed
            );

            $runningAdvance +=
                $extraPayment;

        } else {

            $totalDiscount +=
                $feeDiscountAtAdd;
        }

    }


    /*
    |--------------------------------------------------------------------------
    | PAYMENT
    |--------------------------------------------------------------------------
    */
    elseif (
        $type === 'payment' &&
        !$inactive
    ) {

        $paidAmount = max(
            0,
            (float)($row['paid_amount'] ?? 0)
        );

        $discount = max(
            0,
            (float)($row['discount'] ?? 0)
        );

        $totalPayment +=
            $paidAmount;

        $totalDiscount +=
            $discount;


        /*
         * Discount केवल Due को कम करेगा।
         */
        $discountUsed = min(
            $discount,
            $runningDue
        );

        $runningDue -=
            $discountUsed;


        /*
         * Payment Due को कम करेगा।
         */
        $paymentUsed = min(
            $paidAmount,
            $runningDue
        );

        $runningDue -=
            $paymentUsed;


        /*
         * Due से ज्यादा payment = Advance
         */
        $extraPayment = max(
            0,
            $paidAmount -
            $paymentUsed
        );

        $runningAdvance +=
            $extraPayment;
    }


    /*
    |--------------------------------------------------------------------------
    | DELETED/CANCELLED
    |--------------------------------------------------------------------------
    */
    if ($inactive) {

        $runningDueForDisplay =
            $runningDue;

        $runningAdvanceForDisplay =
            $runningAdvance;

    } else {

        $runningDueForDisplay =
            max(
                0,
                $runningDue
            );

        $runningAdvanceForDisplay =
            max(
                0,
                $runningAdvance
            );
    }


    $row['_calculated_due'] =
        $runningDueForDisplay;

    $row['_calculated_advance'] =
        $runningAdvanceForDisplay;

    $row['_inactive'] =
        $inactive;

    $row['_fee_amount'] =
        $feeAmount;

    $row['_paid_amount'] =
        $paidAmount;

    $row['_discount'] =
        $discount;

    $row['_payment_used'] =
        $paymentUsed;

    $row['_extra_payment'] =
        $extraPayment;

    $calculatedTransactions[] =
        $row;
}


/*
|--------------------------------------------------------------------------
| SUMMARY
|--------------------------------------------------------------------------
*/
$currentDue =
    max(
        0,
        $runningDue
    );

$currentAdvance =
    max(
        0,
        $runningAdvance
    );


/*
|--------------------------------------------------------------------------
| PHOTO
|--------------------------------------------------------------------------
*/
$photo =
    "assets/images/default-user.png";

if (!empty($student['photo'])) {

    $photoPath =
        "../uploads/students/" .
        $student['photo'];

    if (file_exists($photoPath)) {
        $photo = $photoPath;
    }
}


/*
|--------------------------------------------------------------------------
| DATE GROUP
|--------------------------------------------------------------------------
*/
$lastDate = '';

$upiId = 'sxivam@ptaxis';
$upiPayee = 'SHIVAM KUMAR JHA';
$originalDue = max(0, (float)$currentDue);
$discountAmount = min(100, round($originalDue * 0.10, 2));
$payAmount = round(max(0, $originalDue - $discountAmount), 2);

$upiLink =
    'upi://pay?pa=' .
    rawurlencode($upiId) .
    '&pn=' .
    rawurlencode($upiPayee) .
    '&am=' .
    rawurlencode(number_format($payAmount, 2, '.', '')) .
    '&cu=INR';

// Month selection describes entry dates. Account balances and UPI amounts come from the ledger above.
$diaryMonthNames = [1 => 'जनवरी', 'फ़रवरी', 'मार्च', 'अप्रैल', 'मई', 'जून',
    'जुलाई', 'अगस्त', 'सितंबर', 'अक्टूबर', 'नवंबर', 'दिसंबर'];
$diaryPeriods = [];
$diaryRows = [];
$diaryReceiptId = null;
preg_match('/^\X/u', trim((string)$student['student_name']), $diaryInitial);

foreach ($calculatedTransactions as $entry) {
    $entryDate = $entry['payment_date'] ?? $entry['entry_date'] ?? '';
    $stamp = $entryDate !== '' ? strtotime($entryDate) : false;
    // Invalid and undated legacy entries remain visible.
    $periodKey = $stamp === false ? 'undated' : date('Y-m', $stamp);
    if (!isset($diaryPeriods[$periodKey])) {
        $diaryPeriods[$periodKey] = [
            'label' => $stamp === false ? 'बिना तारीख' : $diaryMonthNames[(int)date('n', $stamp)] . ' ' . date('Y', $stamp),
            'fee' => 0.0, 'paid' => 0.0, 'discount' => 0.0
        ];
    }
    $type = strtolower(trim((string)($entry['transaction_type'] ?? '')));
    $isPayment = $type === 'payment';
    $attachedPaid = $type === 'fee' ? max(0, (float)($entry['paid_amount'] ?? 0)) : 0.0;
    $recordedPaid = $isPayment ? $entry['_paid_amount'] : $attachedPaid;
    $recordedDiscount = $type === 'fee' ? max(0, (float)($entry['discount'] ?? 0)) : $entry['_discount'];
    if (!$entry['_inactive']) {
        $diaryPeriods[$periodKey]['fee'] += $entry['_fee_amount'];
        $diaryPeriods[$periodKey]['paid'] += $recordedPaid;
        $diaryPeriods[$periodKey]['discount'] += $recordedDiscount;
        if ($recordedPaid > 0) {
            $diaryReceiptId = (int)$entry['id'];
        }
    }
    $entry['_diary_period'] = $periodKey;
    $entry['_diary_stamp'] = $stamp;
    $entry['_diary_attached'] = $attachedPaid;
    $entry['_diary_discount'] = $recordedDiscount;
    $diaryRows[] = $entry;
}
krsort($diaryPeriods);
if (isset($diaryPeriods['undated'])) {
    $undatedPeriod = $diaryPeriods['undated'];
    unset($diaryPeriods['undated']);
    $diaryPeriods['undated'] = $undatedPeriod;
}
$diaryAccount = [
    'कुल फीस' => money($totalFee),
    'आपने जमा किया (PJMC को मिला)' => money($totalPayment),
    'अब तक मिली छूट' => money($totalDiscount),
    'बाकी फीस' => money($currentDue)
];
if ($currentAdvance > 0) {
    $diaryAccount['अग्रिम जमा'] = money($currentAdvance);
}
?>
<!doctype html>
<html lang="hi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>मेरी फीस डायरी · <?= h($student['student_name']) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<style>
body {
    margin: 0; min-height: 100vh; background-color: #f3f5fa;
    background-image: radial-gradient(ellipse at 14% 4%, #e2ebfa, transparent 48%),
        radial-gradient(ellipse at 86% 22%, #e8e5f7, transparent 46%);
    background-size: 100% 850px; background-repeat: no-repeat;
}
#pj-fees {
    box-sizing: border-box;
    --ink: #192b45; --muted: #51617b; --blue: #2b4b9d; --paid: #155f4c;
    --soft: #e7edfa; --glass: rgba(255,255,255,.74); --line: #cdd7e5;
    --shadow: inset 0 1px 0 #ffffffb5, 0 6px 20px #1b386a0d;
    width: min(100%, 690px); margin: 0 auto; padding: 16px 16px calc(100px + env(safe-area-inset-bottom, 0px));
    color: var(--ink); font: 16px/1.5 system-ui, "Noto Sans Devanagari", "Nirmala UI", sans-serif;
    font-variant-numeric: tabular-nums; overflow-wrap: anywhere;
}
#pj-fees *, #pj-fees *::before, #pj-fees *::after { box-sizing: border-box; }
#pj-fees [hidden] { display: none !important; }
#pj-fees :is(h1,h2,p,dl,dd,ol) { margin: 0; }
#pj-fees button, #pj-fees select { font: inherit; }
#pj-fees button, #pj-fees summary { cursor: pointer; }
#pj-fees .fd-sr { position: absolute; width: 1px; height: 1px; padding: 0; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
#pj-fees :is(button,a,select,summary):focus-visible { outline: 3px solid #507ada; outline-offset: 2px; }
#pj-fees .fd-top, #pj-fees .fd-person, #pj-fees .fd-history-head,
#pj-fees .fd-sheet header, #pj-fees .fd-upi { display: flex; align-items: center; gap: 12px; }
#pj-fees .fd-top { min-width: 0; margin-bottom: 15px; }
#pj-fees .fd-heading { flex: 1; min-width: 0; }
#pj-fees h1 { font-size: clamp(1.25rem, 4vw, 1.75rem); line-height: 1.32; font-weight: 720; letter-spacing: -.02em; }
#pj-fees h2 { font-size: 1.16rem; line-height: 1.4; font-weight: 680; }
#pj-fees .fd-small, #pj-fees .fd-sub { color: var(--muted); font-size: .81rem; }
#pj-fees :is(.fd-back,.fd-statement,.fd-primary,.fd-secondary,.fd-close,.fd-home) {
    min-height: 44px; display: inline-flex; align-items: center; justify-content: center; gap: 8px;
    padding: 8px 14px; border-radius: 12px; border: 0; text-decoration: none; font-weight: 630; line-height: 1.4;
}
#pj-fees :is(.fd-back,.fd-statement,.fd-home) { border: 1px solid #ffffffed; background: var(--glass); box-shadow: var(--shadow); }
#pj-fees .fd-back { width: 44px; flex: none; color: #253758; font-size: 1.22rem; }
#pj-fees .fd-statement { color: #354c70; font-size: .85rem; }
#pj-fees .fd-book {
    position: relative; isolation: isolate; overflow: hidden;
    padding: clamp(18px,4vw,27px); border: 1px solid #9bb4ed77; border-radius: 23px; color: #fff;
    background: radial-gradient(ellipse at 105% 12%,#526dadab 0,transparent 51%),
        linear-gradient(125deg,#132b4b 2%,#1d3863 57%,#313f74);
    box-shadow: inset 0 1px 0 #c5e0ff57, 0 10px 28px -15px #1c3465b3;
}
#pj-fees .fd-book::before {
    content: ""; position: absolute; z-index: -1; pointer-events: none; top: 0; right: 0;
    width: 44%; height: 122px;
    background: radial-gradient(ellipse at 100% 0, transparent 49%, #deedff34 49.5%, transparent 50.4%,
        transparent 58%, #deedff2d 58.5%, transparent 59.4%, transparent 67%, #deedff24 67.5%, transparent 68.4%);
}
#pj-fees .fd-person { min-height: 42px; }
#pj-fees .fd-person strong { font-weight: 650; }
#pj-fees .fd-person .fd-small { color: #c4d5f0; font-size: .76rem; }
#pj-fees .fd-avatar {
    position: relative; flex: none; display: grid; place-items: center; width: 42px; height: 42px;
    overflow: hidden; border-radius: 50%; background: linear-gradient(145deg,#e0edff,#b6c5e7);
    box-shadow: 0 0 0 3px #e3eeff26; color: #263c62; font-weight: 700;
}
#pj-fees .fd-avatar img { position: absolute; inset: 0; object-fit: cover; }
#pj-fees .fd-account-pair { display: grid; grid-template-columns: minmax(0,1.12fr) minmax(0,1fr); align-items: start; margin: 21px 0 16px; }
#pj-fees .fd-amount-card { min-width: 0; }
#pj-fees .fd-kind { display: flex; align-items: center; gap: 6px; margin-bottom: 3px; font-weight: 550; font-size: .86rem; color: #d9e5ff; }
#pj-fees .fd-balance { padding-right: 11px; }
#pj-fees .fd-amount-card strong { display: block; letter-spacing: -.045em; line-height: 1.16; font-family: "Inter",system-ui,sans-serif; }
#pj-fees .fd-balance strong { font-size: clamp(1.68rem,5.8vw,2.52rem); font-weight: 650; }
#pj-fees .fd-received { border-left: 1px solid #d5e6ff40; padding-left: clamp(12px,3vw,22px); }
#pj-fees .fd-received .fd-kind, #pj-fees .fd-received strong { color: #b6f6da; }
#pj-fees .fd-received strong { font-size: clamp(1.35rem,4.7vw,1.94rem); font-weight: 625; }
#pj-fees .fd-received small { display: block; margin-top: 1px; font-size: .71rem; color: #c5dfda; }
#pj-fees .fd-dot { width: 7px; height: 7px; flex: none; border-radius: 50%; background: #81eabd; }
#pj-fees .fd-totals { display: flex; flex-wrap: wrap; gap: 4px 15px; padding-bottom: 12px; border-bottom: 1px solid #d5e6ff34; }
#pj-fees .fd-totals > div { display: inline-flex; align-items: baseline; gap: 5px; font-size: .82rem; }
#pj-fees .fd-totals dt { color: #c1d1e8; font-weight: 450; }
#pj-fees .fd-totals dd { color: #f2f6ff; font-weight: 630; }
#pj-fees .fd-advance dd { color: #bcf6d8; }
#pj-fees .fd-call { margin-top: 7px; }
#pj-fees .fd-offer { display: flex; align-items: center; justify-content: space-between; gap: 8px; min-height: 36px; color: #e0eafa; font-size: .85rem; }
#pj-fees .fd-offer b { color: #fff; margin-left: 4px; }
#pj-fees .fd-info-btn { width:44px; height:44px; margin-right:-10px; display:grid; place-items:center; background:transparent; border:0; color:#dce8ff; }
#pj-fees .fd-info-btn span { width:17px; height:17px; border:1px solid currentColor; border-radius:50%; font:600 13px/16px Georgia,serif; }
#pj-fees .fd-positive { color: #bcf6d8; padding-top: 7px; font-size: .88rem; font-weight: 600; }
#pj-fees .fd-text { min-height: 40px; padding: 4px 0; color: #dce8ff; font-size: .81rem; background: transparent; border: 0; text-decoration: underline; text-underline-offset: 3px; }
#pj-fees .fd-primary { background: linear-gradient(125deg,#234b9e,#31458e); color: white; }
#pj-fees .fd-secondary { background: #e6edfa; color: #253f7d; }
#pj-fees .fd-call :is(.fd-primary,.fd-secondary) {
    width: 100%; min-height: 47px; justify-content: space-between;
    color: #193a68; background: linear-gradient(104deg,#fff,#e6eeff); border: 1px solid #fff9;
    box-shadow: inset 0 1px 0 #fff,0 3px 9px #101c342b; font-weight: 700;
}
#pj-fees .fd-next { font: 500 19px/1 system-ui,sans-serif; }
#pj-fees .fd-home { width: 100%; justify-content: space-between; margin-top: 10px; color: #2b4367; padding-inline: 15px; }
#pj-fees .fd-home i { margin-right: 6px; color: #4f6690; }
#pj-fees .fd-history { min-width: 0; margin-top: 24px; }
#pj-fees .fd-history-head, #pj-fees .fd-sheet header, #pj-fees .fd-upi { justify-content: space-between; }
#pj-fees .fd-history-head { gap: 8px; flex-wrap: wrap; margin-bottom: 10px; }
#pj-fees .fd-filter select { min-height: 44px; max-width: 100%; border-radius: 11px; padding: 6px 9px; font-size: .83rem;
    color: #354866; background: #ffffffb8; border: 1px solid #cbd5e3; }
#pj-fees .fd-period-sum { margin: 0 0 10px; color: var(--muted); font-size: .84rem; }
#pj-fees .fd-empty { display: grid; justify-items: center; text-align: center; gap: 8px;
    background: var(--glass); border: 1px solid #d8dfeb; border-radius: 16px; padding: 25px 14px; }
#pj-fees .fd-empty span { color: var(--muted); font-size: .85rem; }
#pj-fees .fd-list { display: grid; gap: 10px; }
#pj-fees .fd-entry {
    --row-accent: #586888; --row-ink: #34445e; --row-muted: #4c5e78; --row-edge: #c5d1e2;
    --row-top: #f5f7fb; --row-bottom: #e7edf8;
    overflow: hidden; scroll-margin-top: 14px; padding-inline: 14px; border-radius: 15px;
    background: linear-gradient(108deg,var(--row-top),var(--row-bottom)); border: 1px solid var(--row-edge);
    box-shadow: inset 3px 0 var(--row-accent),inset 0 1px #ffffffae,0 3px 10px #23375708;
    color: var(--row-ink);
}
#pj-fees .fd-row-received {
    --row-accent: #208562; --row-ink: #104d39; --row-muted: #346551;
    --row-edge: #aad7c5; --row-top: #e0f5eade; --row-bottom: #c4ead7ed;
}
#pj-fees .fd-row-charge {
    --row-accent: #b64c57; --row-ink: #7c2834; --row-muted: #834653;
    --row-edge: #e7b7bc; --row-top: #fce8e7ef; --row-bottom: #f7d4d6ef;
}
#pj-fees .fd-row-discount { --row-accent: #7c5e9d; --row-ink: #5b377a; --row-edge: #d7c9e5; --row-top: #f5effa; --row-bottom: #eadff2; }
#pj-fees .fd-row-void { --row-accent: #88909d; --row-top: #f3f4f7; --row-bottom: #e8ebf0; }
#pj-fees .fd-row-void .fd-entry-end b { text-decoration: line-through; }
#pj-fees .fd-entry summary { display: grid; grid-template-columns: 53px minmax(0,1fr) minmax(50px,auto);
    align-items: start; gap: 4px 12px; padding: 13px 0; min-height: 76px; list-style: none; }
#pj-fees .fd-entry summary:focus-visible { outline-offset: -2px; border-radius: 8px; }
#pj-fees .fd-entry summary::-webkit-details-marker { display: none; }
#pj-fees .fd-date { grid-row: 1 / span 2; display: flex; flex-direction: column; align-items: center;
    overflow: hidden; line-height: 1.15; border: 1px solid var(--row-edge); border-radius: 9px;
    background: #ffffff82; color: var(--row-ink); padding-bottom: 4px; }
#pj-fees .fd-date span { width: 100%; background: #ffffff60; border-bottom: 1px solid var(--row-edge); font-size: .7rem; padding: 4px 1px 3px; text-align: center; }
#pj-fees .fd-date b { font: 650 1.25rem/1.13 system-ui,sans-serif; margin: 3px 0 1px; }
#pj-fees .fd-date small { font-size: .68rem; color: var(--row-muted); }
#pj-fees .fd-entry-main strong { display: block; color: var(--row-ink); font-size: .98rem; font-weight: 670; }
#pj-fees .fd-entry-main .fd-small { display: block; margin-top: 2px; color: var(--row-muted); font-size: .78rem; }
#pj-fees .fd-entry-end { text-align: right; max-width: 13em; }
#pj-fees .fd-entry-end b { display: block; font-size: 1.06rem; letter-spacing: -.025em; }
#pj-fees .fd-more { display: inline-flex; align-items: center; gap: 4px; font-size: .76rem; font-weight: 550; color: var(--row-ink); }
#pj-fees .fd-more-open, #pj-fees .fd-entry[open] .fd-more-closed { display: none; }
#pj-fees .fd-entry[open] .fd-more-open { display: inline; }
#pj-fees .fd-status { display: inline-block; font-size: .71rem; color: var(--row-ink); border: 1px solid var(--row-edge); border-radius: 6px; padding: 0 5px; }
#pj-fees .fd-row-payment, #pj-fees .fd-row-balance { grid-column: 2 / -1; font-size: .75rem; color: var(--row-muted); }
#pj-fees .fd-row-payment { display: flex; flex-wrap: wrap; gap: 2px 6px; align-items: baseline; justify-self: start; font-weight: 600; }
#pj-fees .fd-row-charge .fd-row-payment, #pj-fees .fd-row-charge .fd-attached-amount { color: #134d38; background: #d0efdb; border: 1px solid #a5cfb5; border-radius: 6px; padding: 3px 7px; }
#pj-fees .fd-row-charge .fd-attached-amount :is(dt,dd) { color: inherit; }
#pj-fees .fd-entry-detail { padding: 0 0 13px; }
#pj-fees .fd-lines { border-radius: 11px; padding: 8px 12px; background: rgba(227,236,255,.68); }
#pj-fees .fd-lines > div { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; padding: 5px 0; }
#pj-fees .fd-lines dt { color: var(--muted); font-size: .9rem; font-weight: 520; }
#pj-fees .fd-lines dd { min-width: 0; text-align: right; font-weight: 640; }
#pj-fees .fd-net { border-top: 1px dashed #a4b3d3; margin-top: 5px; }
#pj-fees .fd-net dd { color: var(--blue); }
#pj-fees .fd-note { padding: 9px 2px 1px; font-size: .87rem; color: var(--muted); }
#pj-fees .fd-modal { inset: auto 0 0; width: min(100%, 570px); max-width: 100%; max-height: 88vh; max-height: 88dvh; padding: 0;
    position: fixed; border: 1px solid var(--line); border-bottom: 0; margin: 0 auto; overflow: auto;
    overscroll-behavior: contain; color: var(--ink); background: rgba(244,248,255,.95); border-radius: 22px 22px 0 0; box-shadow: var(--shadow); }
#pj-fees .fd-modal:not([open]) { display: none; }
#pj-fees .fd-modal::backdrop { background: #16264b9c; }
#pj-fees .fd-modal.fd-fallback { z-index: 2147483647; box-shadow: 0 0 0 100vmax #16264b9c; }
#pj-fees .fd-sheet { padding: 12px 20px calc(18px + env(safe-area-inset-bottom, 0px)); }
#pj-fees .fd-sheet::before { display: block; content: ""; width: 34px; height: 4px; border-radius: 4px; margin: 0 auto 5px; background: #bdc9e2; }
#pj-fees .fd-close { width: 44px; flex: none; color: var(--ink); background: transparent; font-size: 1.5rem; }
#pj-fees .fd-sheet .fd-sub, #pj-fees .fd-sheet .fd-eyebrow { margin: 4px 0 9px; }
#pj-fees .fd-full { width: 100%; margin-top: 12px; }
#pj-fees .fd-apps { text-align: center; padding-top: 4px; }
#pj-fees .fd-steps { padding-left: 1.3rem; }
#pj-fees .fd-steps li { padding: 4px 0; }
#pj-fees .fd-qr { margin-top: 10px; border-block: 1px solid var(--line); }
#pj-fees .fd-qr summary { cursor: pointer; padding: 11px 0; color: var(--blue); }
#fd-qr-code { margin: 4px auto 12px; width: fit-content; max-width: 100%; background: white; color: var(--ink); padding: 15px; }
#fd-qr-code canvas, #fd-qr-code img { max-width: 100%; height: auto; }
#pj-fees .fd-upi { padding-top: 10px; flex-wrap: wrap; }
#pj-fees .fd-upi small, #pj-fees .fd-upi strong { display: block; }
#pj-fees .fd-feedback:not(:empty) { margin-top: 9px; color: var(--blue); font-size: .84rem; }
#pj-fees .fd-entry-detail .fd-lines { background: #ffffff80; }
#pj-fees .fd-entry-detail :is(dt,.fd-note) { color: var(--row-muted); }
#pj-fees .fd-entry-detail .fd-net { border-color: var(--row-edge); }
#pj-fees .fd-entry-detail .fd-net dd { color: var(--row-ink); }
#pj-fees .fd-sheet .fd-eyebrow { font-size: .85rem; font-weight: 650; }
@supports ((backdrop-filter: blur(1px)) or (-webkit-backdrop-filter: blur(1px))) {
    #pj-fees :is(.fd-back,.fd-statement,.fd-home,.fd-modal) { -webkit-backdrop-filter: blur(14px); backdrop-filter: blur(14px); }
}
@media (max-width: 460px) {
    #pj-fees { padding: 13px 12px calc(100px + env(safe-area-inset-bottom, 0px)); }
    #pj-fees .fd-top { gap: 8px; } #pj-fees .fd-statement { padding-inline: 9px; }
    #pj-fees .fd-entry { padding-inline: 11px; }
    #pj-fees .fd-entry summary { grid-template-columns: 44px minmax(0,1fr) minmax(62px,auto); column-gap: 8px; }
    #pj-fees .fd-entry-end { max-width: 7.5em; }
}
@media (min-width: 960px) {
    #pj-fees { width: min(100%, 1140px); display: grid; grid-template-columns: minmax(0,.82fr) minmax(0,1.18fr);
        gap: 0 26px; align-items: start; padding-top: 30px; }
    #pj-fees .fd-top { grid-column: 1/-1; margin-bottom: 24px; }
    #pj-fees .fd-history { margin-top: 0; }
}
@media (prefers-reduced-transparency: reduce) {
    #pj-fees :is(.fd-top,.fd-back,.fd-statement,.fd-home,.fd-modal) { background: #f7f9ff; -webkit-backdrop-filter: none; backdrop-filter: none; }
    #pj-fees .fd-row-charge { background: #f9dfe0; } #pj-fees .fd-row-received { background: #d9efe3; }
}

/* PJMC dashboard-matched soft glass theme */
body { background: #e7eaee; background-image: none; }
#pj-fees { --ink:#343e4b; --muted:#606c7b; --blue:#5b7dca; --glass:#e7eaee; --line:#d0d6de; --shadow:5px 5px 12px #b9c0ca88,-5px -5px 12px #ffffffdd; padding-inline:12px; }
#pj-fees :is(.fd-back,.fd-statement,.fd-home,.fd-book,.fd-modal,.fd-empty) { background:#e7eaee; color:var(--ink); border:1px solid #f5f7fa; box-shadow:var(--shadow); }
#pj-fees .fd-book { padding:14px; border-radius:19px; }
#pj-fees .fd-book::before { display:none; }
#pj-fees .fd-person .fd-small,#pj-fees .fd-kind,#pj-fees .fd-totals dt,#pj-fees .fd-offer,#pj-fees .fd-text,#pj-fees .fd-info-btn { color:var(--muted); }
#pj-fees .fd-avatar { background:linear-gradient(135deg,#cbd1d9,#fff); box-shadow:inset 3px 3px 7px #b9c0ca80; }
#pj-fees .fd-account-pair { margin:12px 0 9px; grid-template-columns:1fr 1fr; }
#pj-fees .fd-received { text-align:right; border-color:#cbd1d9; padding-left:8px; }
#pj-fees .fd-received .fd-kind { justify-content:flex-end; }
#pj-fees .fd-received :is(.fd-kind,strong,small),#pj-fees .fd-positive,#pj-fees .fd-advance dd { color:#39755d; }
#pj-fees .fd-amount-card strong { font-size:clamp(1.25rem,5vw,2rem); }
#pj-fees .fd-totals { border-color:#cbd1d9; padding-bottom:7px; }
#pj-fees .fd-totals dd,#pj-fees .fd-offer b { color:var(--ink); }
#pj-fees .fd-call :is(.fd-primary,.fd-secondary),#pj-fees .fd-primary { background:linear-gradient(135deg,#6889d3,#4d6db6); color:white; border:1px solid #ffffff80; box-shadow:3px 3px 8px #b9c0ca; }
#pj-fees .fd-secondary,#pj-fees .fd-filter select { background:#e7eaee; color:#405b91; box-shadow:inset 2px 2px 5px #cbd1d9,inset -2px -2px 5px #fff; }
#pj-fees .fd-history { margin-top:17px; }
#pj-fees .fd-list { gap:5px; }
#pj-fees .fd-group { display:flex; flex-direction:column; gap:3px; min-width:0; align-items:flex-start; }
#pj-fees .fd-group.fd-payment-side { align-items:flex-end; }
#pj-fees .fd-day { align-self:center; background:#dce1e8; color:#536173; border:1px solid #f5f7fa; border-radius:30px; padding:2px 12px; font-size:.72rem; }
#pj-fees .fd-entry { width:min(76%,360px); padding:0 9px; border:1px solid #ffffffc0; border-radius:13px; box-shadow:3px 3px 7px #b9c0ca88,-2px -2px 6px #ffffffcc; }
#pj-fees .fd-row-charge { --row-top:#f7edef; --row-bottom:#eadce0; --row-ink:#864657; --row-muted:#79505c; --row-edge:#d9c0c7; }
#pj-fees .fd-row-received { --row-top:#edf5f0; --row-bottom:#dceae3; --row-ink:#34634f; --row-muted:#466b59; --row-edge:#c2d7cc; }
#pj-fees .fd-entry summary { grid-template-columns:30px minmax(0,1fr) auto; gap:2px 7px; padding:7px 0; min-height:0; align-items:center; }
#pj-fees .fd-direction { grid-row:1 / span 2; display:grid; place-items:center; width:30px; height:30px; border-radius:9px; background:linear-gradient(135deg,var(--row-edge),#fff); box-shadow:inset 2px 2px 4px #00000012; font-size:1.1rem; }
#pj-fees .fd-entry-main strong { font-size:.8rem; }
#pj-fees .fd-entry-main .fd-small { font-size:.69rem; }
#pj-fees .fd-entry-end b { font-size:1rem; }
#pj-fees .fd-more { font-size:.65rem; }
#pj-fees .fd-row-payment { grid-column:2 / -1; font-size:.7rem; }
#pj-fees .fd-outside-balance { color:#596675; font-size:.72rem; padding:0 3px; }
#pj-fees .fd-entry[open] { width:min(92%,460px); }
#pj-fees .fd-entry-detail .fd-lines { padding:6px; }
#pj-fees .fd-entry-detail .fd-lines dt { font-size:.75rem; }
#pj-fees .fd-entry-detail .fd-lines dd { font-size:.8rem; }
#pj-fees .fd-modal { background:#e7eaee; }
@media(max-width:360px){ #pj-fees .fd-entry { width:84%; } #pj-fees .fd-entry[open] { width:100%; } }
@media(min-width:960px){ #pj-fees .fd-history { margin-top:0; } }

</style>
</head>
<body>
<main id="pj-fees">
  <header class="fd-top">
    <a class="fd-back" href="dashboard.php" aria-label="डैशबोर्ड पर वापस जाएँ"><span aria-hidden="true">←</span></a>
    <div class="fd-heading"><h1>मेरी फीस डायरी</h1><span class="fd-small">PJMC · छात्र खाता</span></div>
    <a class="fd-statement" href="statement/stetment.php"><i aria-hidden="true" class="fa-regular fa-file-lines"></i> स्टेटमेंट</a>
  </header>
  <div class="fd-overview">
  <section class="fd-book" aria-labelledby="fd-account">
    <div class="fd-person">
      <span class="fd-avatar" aria-hidden="true"><span><?= h($diaryInitial[0] ?? '•') ?></span><img src="<?= h($photo) ?>" width="42" height="42" alt="" onerror="this.hidden=true"></span>
      <div><strong><?= h($student['student_name']) ?></strong><div class="fd-small">छात्र ID #<?= $studentId ?></div></div>
    </div>
    <h2 class="fd-sr" id="fd-account">पूरे खाते का हिसाब</h2>
    <div class="fd-account-pair">
      <div class="fd-amount-card fd-balance">
        <span class="fd-kind">कुल फीस</span><strong><?= money($totalFee) ?></strong>
      </div>
      <div class="fd-amount-card fd-received">
        <span class="fd-kind"><span class="fd-dot" aria-hidden="true"></span>आपने जमा किया</span>
        <strong><?= money($totalPayment) ?></strong><small lang="en">Received</small>
      </div>
    </div>
    <dl class="fd-totals">
      <div><dt>बाकी फीस</dt><dd><?= money($currentDue) ?></dd></div>
      <div><dt>मिली छूट</dt><dd><?= money($totalDiscount) ?></dd></div>
      <?php if ($currentAdvance > 0): ?><div class="fd-advance"><dt>अग्रिम जमा</dt><dd><?= money($currentAdvance) ?></dd></div><?php endif; ?>
    </dl>
    <div class="fd-call">
      <?php if ($currentDue > 0): ?>
        <div class="fd-offer"><span>UPI पर छूट <b><?= money($discountAmount) ?></b></span>
          <button type="button" class="fd-info-btn" data-open="fd-info" aria-label="छूट और भुगतान की जानकारी"><span aria-hidden="true">i</span></button></div>
        <button type="button" class="fd-primary" data-open="fd-pay"><span>UPI से <?= money($payAmount) ?> दें</span><span class="fd-next" aria-hidden="true">→</span></button>
      <?php else: ?>
        <div><div class="fd-positive"><?= $currentAdvance > 0 ? 'अभी कोई बकाया नहीं है' : ($totalFee > 0 ? 'फीस का हिसाब पूरा है' : 'अभी कोई फीस बकाया नहीं है') ?></div>
          <button type="button" class="fd-text" data-open="fd-info">भुगतान की जानकारी</button></div>
        <?php if ($diaryReceiptId !== null): ?>
          <a class="fd-secondary" data-receipt-link href="#fd-entry-<?= $diaryReceiptId ?>">आखिरी जमा का विवरण देखें</a>
        <?php else: ?>
          <a class="fd-secondary" href="statement/stetment.php">स्टेटमेंट देखें</a>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </section>

  <button type="button" class="fd-home" data-open="fd-family"><span><i aria-hidden="true" class="fa-solid fa-house"></i> घर पर हिसाब दिखाएँ</span><span aria-hidden="true">→</span></button>

  </div>

  <section aria-labelledby="fd-history-title" class="fd-history">
    <header class="fd-history-head"><h2 id="fd-history-title">लेन-देन</h2>
      <?php if ($diaryPeriods): ?><label class="fd-filter" hidden><span class="fd-sr">एंट्री का महीना</span>
        <select id="fd-month"><option value="all">सभी महीने</option>
          <?php foreach ($diaryPeriods as $key => $period): ?>
            <option value="<?= h($key) ?>" data-fee="<?= h(money($period['fee'])) ?>" data-paid="<?= h(money($period['paid'])) ?>" data-discount="<?= h(money($period['discount'])) ?>"><?= h($period['label']) ?></option>
          <?php endforeach; ?>
        </select></label><?php endif; ?>
    </header>
    <p class="fd-period-sum" id="fd-period-sum" aria-live="polite" hidden></p>
    <?php if (!$diaryRows): ?>
      <div class="fd-empty"><i aria-hidden="true" class="fa-regular fa-calendar"></i><strong>अभी कोई एंट्री नहीं है</strong><span>फीस जुड़ने या जमा होने पर उसका विवरण यहाँ दिखेगा।</span></div>
    <?php else: ?>
      <div class="fd-list">
      <?php foreach ($diaryRows as $row):
          $id = (int)$row['id'];
          $entryType = strtolower(trim((string)($row['transaction_type'] ?? '')));
          $isPayment = $entryType === 'payment';
          $isFee = $entryType === 'fee';
          $inactive = $row['_inactive'];
          $stamp = $row['_diary_stamp'];
          $entryDate = $row['payment_date'] ?? $row['entry_date'] ?? '';
          $time = $row['payment_time'] ?? $row['entry_time'] ?? '';
          $monthAndYear = trim(($row['month'] ?? '') . ' ' . ($row['year'] ?? ''));
          $receipt = trim((string)($row['receipt_no'] ?? ''));
          $mode = trim((string)($row['payment_mode'] ?? ''));
          $feeType = trim((string)($row['fee_type'] ?? ''));
          $remarks = trim((string)($row['remarks'] ?? ''));
          // An inactive entry can still show the amount originally recorded in its receipt.
          $amount = $inactive ? (float)($isPayment ? ($row['paid_amount'] ?? 0) : ($row['amount'] ?? 0))
                              : ($isPayment ? $row['_paid_amount'] : $row['_fee_amount']);
          $balanceText = $row['_calculated_advance'] > 0 ? 'अग्रिम ' . money($row['_calculated_advance']) : 'बाकी ' . money($row['_calculated_due']);
          $isReceipt = $isPayment || $row['_diary_attached'] > 0;
          $discountShown = $inactive ? max(0, (float)($row['discount'] ?? 0)) : $row['_diary_discount'];
          $summaryAmount = $amount;
          if ($inactive) {
              $tone = 'void';
              $label = ($row['status'] ?? '') === 'Cancelled' ? 'रद्द एंट्री' : 'हटाई गई एंट्री';
              $context = $isPayment ? 'भुगतान का रिकॉर्ड' : 'फीस का रिकॉर्ड';
          } elseif ($isPayment && $amount > 0) {
              $tone = 'received';
              $label = 'आपने जमा किया';
              $context = 'PJMC को मिला' . ($mode !== '' ? ' · ' . $mode : '');
          } elseif ($isPayment && $discountShown > 0) {
              $tone = 'discount';
              $label = 'फीस में छूट मिली';
              $context = 'बिना भुगतान की छूट';
              $summaryAmount = $discountShown;
          } elseif ($isFee) {
              $tone = 'charge';
              $label = 'फीस जुड़ी';
              $context = trim($feeType . ($feeType !== '' && $monthAndYear !== '' ? ' · ' : '') . $monthAndYear);
          } else {
              $tone = 'other';
              $label = $isPayment ? 'भुगतान की एंट्री' : 'खाते की एंट्री';
              $context = $mode;
          }
      ?>
        <div class="fd-group <?= $isPayment ? 'fd-payment-side' : 'fd-fee-side' ?>" data-month="<?= h($row['_diary_period']) ?>" data-day="<?= h($stamp !== false ? date('Y-m-d', $stamp) : 'undated') ?>">
          <div class="fd-day"><?= $stamp !== false ? h(date('d', $stamp) . ' ' . $diaryMonthNames[(int)date('n', $stamp)] . ' ' . date('Y', $stamp)) : 'बिना तारीख' ?></div>
        <details class="fd-entry fd-row-<?= $tone ?>" data-month="<?= h($row['_diary_period']) ?>" id="fd-entry-<?= $id ?>">
          <summary>
            <span class="fd-direction" aria-hidden="true"><i class="fa-solid <?= $inactive ? 'fa-ban' : ($tone === 'discount' ? 'fa-tag' : ($isPayment ? 'fa-arrow-down' : 'fa-arrow-up')) ?>"></i></span>
            <span class="fd-entry-main"><strong><?= h($label) ?></strong>
              <?php if ($context !== ''): ?><span class="fd-small"><?= h($context) ?></span><?php endif; ?>
              <?php if (!empty($row['edited_at'])): ?><span class="fd-status">संशोधित</span><?php endif; ?>
            </span>
            <span class="fd-entry-end"><b><?= money($summaryAmount) ?></b>
              <span class="fd-more"><?= $time !== '' ? displayTime($time) : '' ?> <i class="fa-solid fa-chevron-down" aria-hidden="true"></i></span>
            </span>
            <?php if (!$inactive): ?>
              <?php if ($isFee && $row['_diary_attached'] > 0): ?>
                <span class="fd-row-payment"><span>✓ आपने साथ में जमा किया</span><b><?= money($row['_diary_attached']) ?></b></span>
              <?php endif; ?>

            <?php endif; ?>
          </summary>
          <div class="fd-entry-detail">
            <dl class="fd-lines">
              <div><dt><?= $isPayment ? 'जमा राशि' : 'फीस की राशि' ?></dt><dd><?= money($amount) ?></dd></div>
              <?php if (!$isPayment && $row['_diary_attached'] > 0): ?><div class="fd-attached-amount"><dt>साथ में जमा</dt><dd><?= money($row['_diary_attached']) ?></dd></div><?php endif; ?>
              <?php if ($isPayment || (float)($row['discount'] ?? 0) > 0): ?><div><dt>छूट</dt><dd><?= money($inactive ? (float)($row['discount'] ?? 0) : $row['_diary_discount']) ?></dd></div><?php endif; ?>
              <?php if (!$isPayment && $feeType !== ''): ?><div><dt>फीस का प्रकार</dt><dd><?= h($feeType) ?></dd></div><?php endif; ?>
              <?php if (!$isPayment && $monthAndYear !== ''): ?><div><dt>फीस की अवधि</dt><dd><?= h($monthAndYear) ?></dd></div><?php endif; ?>
              <?php if (!$isPayment && (float)($row['fine'] ?? 0) > 0): ?><div><dt>जुर्माना</dt><dd><?= money($row['fine']) ?></dd></div><?php endif; ?>
              <div><dt>एंट्री की तारीख</dt><dd><?= $entryDate !== '' ? displayDate($entryDate) : 'उपलब्ध नहीं' ?></dd></div>
              <?php if ($time !== ''): ?><div><dt>समय</dt><dd><?= displayTime($time) ?></dd></div><?php endif; ?>
              <?php if ($isReceipt): ?><div><dt>भुगतान का तरीका</dt><dd><?= $mode !== '' ? h($mode) : '—' ?></dd></div><?php endif; ?>
              <?php if ($receipt !== ''): ?><div><dt>रसीद नंबर</dt><dd><?= h($receipt) ?></dd></div><?php endif; ?>
              <div class="fd-net"><dt>एंट्री के बाद खाता</dt><dd><?= h($balanceText) ?></dd></div>
            </dl>
            <?php if ($remarks !== ''): ?><p class="fd-note"><?= nl2br(h($remarks)) ?></p><?php endif; ?>
            <?php if ($inactive): ?><p class="fd-note">इस एंट्री का असर खाते के बकाये पर नहीं पड़ता।</p><?php endif; ?>
          </div>
        </details>
          <span class="fd-outside-balance"><?= $inactive ? 'खाते के हिसाब से बाहर' : h($balanceText) ?></span>
        </div>
      <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <dialog class="fd-modal" id="fd-family" aria-labelledby="fd-family-title"><div class="fd-sheet">
    <header><h2 id="fd-family-title">घर के लिए फीस का हिसाब</h2><button type="button" class="fd-close" data-close aria-label="बंद करें">×</button></header>
    <div id="fd-family-copy"><p class="fd-sub">PJMC · <?= h($student['student_name']) ?> · छात्र ID #<?= $studentId ?></p>
      <p class="fd-eyebrow">पूरे खाते का हिसाब</p>
      <dl class="fd-lines"><?php foreach ($diaryAccount as $label => $value): ?>
        <div><dt><?= h($label) ?></dt><dd><?= h($value) ?></dd></div><?php endforeach; ?></dl>
      <?php if ($currentDue > 0): ?><p class="fd-note">UPI पर <?= money($discountAmount) ?> छूट के बाद देय राशि <?= money($payAmount) ?> है।</p><?php endif; ?>
    </div>
    <button type="button" class="fd-secondary fd-full" data-copy="family"><i aria-hidden="true" class="fa-regular fa-copy"></i> हिसाब कॉपी करें</button>
    <p class="fd-feedback" role="status"></p>
  </div></dialog>

  <dialog class="fd-modal" id="fd-info" aria-labelledby="fd-info-title"><div class="fd-sheet">
    <header><h2 id="fd-info-title">UPI से फीस कैसे दें?</h2><button type="button" class="fd-close" data-close aria-label="बंद करें">×</button></header>
    <ol class="fd-steps"><li>डायरी में भुगतान बटन दबाएँ। बाकी फीस, छूट और देय राशि साथ दिखेंगी।</li>
      <li>ऑनलाइन भुगतान पर 10% छूट मिलती है, अधिकतम ₹100।</li>
      <li>अपना UPI ऐप खोलें या दूसरे फ़ोन से QR स्कैन करें। ऐप में नाम और राशि देखकर भुगतान करें।</li>
      <li>भुगतान के बाद UTR नंबर या स्क्रीनशॉट संभालकर रखें।</li></ol>
    <p class="fd-note">UPI ID · <?= h($upiId) ?></p>
    <button type="button" class="fd-secondary fd-full" data-close>समझ गया</button>
  </div></dialog>

  <?php if ($currentDue > 0): ?>
  <dialog class="fd-modal" id="fd-pay" aria-labelledby="fd-pay-title"><div class="fd-sheet">
    <header><h2 id="fd-pay-title">फीस भुगतान</h2><button type="button" class="fd-close" data-close aria-label="बंद करें">×</button></header>
    <p class="fd-sub"><?= h($student['student_name']) ?> · पूरे खाते का बकाया</p>
    <dl class="fd-lines"><div><dt>बाकी फीस</dt><dd><?= money($originalDue) ?></dd></div>
      <div><dt>UPI छूट <small>(अधिकतम ₹100)</small></dt><dd>−<?= money($discountAmount) ?></dd></div>
      <div class="fd-net"><dt>UPI से अभी देना है</dt><dd><?= money($payAmount) ?></dd></div></dl>
    <a class="fd-primary fd-full" id="fd-upi-link" href="<?= h($upiLink) ?>"><i aria-hidden="true" class="fa-solid fa-mobile-screen"></i> UPI ऐप से <?= money($payAmount) ?> दें</a>
    <p class="fd-sub fd-apps">PhonePe · Paytm · Google Pay · अन्य UPI ऐप</p>
    <details class="fd-qr"><summary>दूसरे फ़ोन से भुगतान के लिए QR दिखाएँ</summary>
      <div id="fd-qr-code" aria-label="फीस भुगतान का UPI QR"></div></details>
    <div class="fd-upi"><div><small>UPI ID</small><strong id="fd-upi-id"><?= h($upiId) ?></strong></div>
      <button type="button" class="fd-secondary" data-copy="upi">कॉपी करें</button></div>
    <p class="fd-feedback" role="status"></p>
  </div></dialog>
  <?php endif; ?>
</main>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
(() => {
    'use strict';
    const diary = document.getElementById('pj-fees');
    const month = diary.querySelector('#fd-month');
    const entries = diary.querySelectorAll('.fd-entry');
    const groups = diary.querySelectorAll('.fd-group');
    function updateDays() {
        let previous = null;
        groups.forEach(group => {
            if (group.hidden) return;
            group.querySelector('.fd-day').hidden = group.dataset.day === previous;
            previous = group.dataset.day;
        });
    }
    updateDays();
    const periodSummary = diary.querySelector('#fd-period-sum');
    const backdrop = document.body;
    let currentDialog = null;
    let returnFocus = null;
    let previousOverflow = '';

    function filterEntries() {
        const selected = month.options[month.selectedIndex];
        const showAll = selected.value === 'all';
        groups.forEach(group => { group.hidden = !showAll && group.dataset.month !== selected.value; });
        updateDays();
        periodSummary.hidden = showAll;
        periodSummary.textContent = showAll ? '' : selected.text + ' की एंट्री · फीस जुड़ी ' + selected.dataset.fee
            + ' · आपने जमा किया ' + selected.dataset.paid + ' · छूट ' + selected.dataset.discount;
    }

    if (month) {
        month.closest('label').hidden = false;
        month.addEventListener('change', filterEntries);
        filterEntries();
    }

    function finishClose(dialog) {
        if (dialog !== currentDialog) return;
        dialog.classList.remove('fd-fallback');
        currentDialog = null;
        backdrop.style.overflow = previousOverflow;
        if (returnFocus) returnFocus.focus();
        returnFocus = null;
    }

    function dismiss(dialog) {
        if (!dialog || !dialog.hasAttribute('open')) return;
        if (typeof dialog.close === 'function') {
            dialog.close();
        } else {
            dialog.removeAttribute('open');
            finishClose(dialog);
        }
    }

    diary.querySelectorAll('dialog').forEach(dialog => {
        dialog.addEventListener('close', () => finishClose(dialog));
        dialog.addEventListener('click', event => {
            if (event.target === dialog) dismiss(dialog);
        });
    });

    async function copyText(text, dialog) {
        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
            try { await navigator.clipboard.writeText(text); return true; } catch (error) { /* Try the WebView fallback. */ }
        }
        const field = document.createElement('textarea');
        field.value = text;
        field.setAttribute('readonly', '');
        field.style.cssText = 'position:fixed;left:0;top:0;opacity:0';
        const focusBeforeCopy = document.activeElement;
        dialog.appendChild(field);
        try {
            field.focus(); field.select(); field.setSelectionRange(0, text.length);
            return document.execCommand('copy');
        } catch (error) {
            return false;
        } finally {
            field.remove();
            if (focusBeforeCopy) focusBeforeCopy.focus();
        }
    }

    diary.addEventListener('click', async event => {
        const control = event.target.closest('[data-open],[data-close],[data-copy],[data-receipt-link]');
        if (!control) return;
        if (control.hasAttribute('data-open')) {
            const dialog = document.getElementById(control.dataset.open);
            if (!dialog || currentDialog) return;
            previousOverflow = backdrop.style.overflow;
            returnFocus = control;
            currentDialog = dialog;
            const feedback = dialog.querySelector('.fd-feedback');
            if (feedback) feedback.textContent = '';
            if (typeof dialog.showModal === 'function') {
                dialog.showModal();
            } else {
                dialog.setAttribute('open', '');
                dialog.classList.add('fd-fallback');
            }
            backdrop.style.overflow = 'hidden';
            dialog.querySelector('[data-close]').focus();
        } else if (control.hasAttribute('data-close')) {
            dismiss(control.closest('dialog'));
        } else if (control.hasAttribute('data-receipt-link')) {
            const entry = diary.querySelector(control.hash);
            if (entry) {
                if (month && entry.closest('.fd-group').hidden) { month.value = 'all'; filterEntries(); }
                entry.open = true;
                entry.querySelector('summary').focus();
            }
        } else {
            const dialog = control.closest('dialog');
            const isUpi = control.dataset.copy === 'upi';
            let text;
            if (isUpi) {
                text = diary.querySelector('#fd-upi-id').textContent.trim();
            } else {
                const content = diary.querySelector('#fd-family-copy');
                const lines = Array.from(content.querySelectorAll('p,dl > div')).map(node =>
                    node.tagName === 'DIV'
                    ? node.querySelector('dt').innerText + ' · ' + node.querySelector('dd').innerText
                    : node.innerText);
                text = lines.join('\n');
            }
            const copied = await copyText(text, dialog);
            dialog.querySelector('.fd-feedback').textContent = copied
                ? (isUpi ? 'UPI ID कॉपी हो गई।' : 'हिसाब कॉपी हो गया।')
                : (isUpi ? 'कॉपी करने के लिए ऊपर दी गई UPI ID को दबाकर चुनें।' : 'कॉपी करने के लिए ऊपर दिया गया हिसाब दबाकर चुनें।');
        }
    });

    document.addEventListener('keydown', event => {
        if (currentDialog && currentDialog.classList.contains('fd-fallback') && event.key === 'Escape') dismiss(currentDialog);
    });

    const qr = diary.querySelector('.fd-qr');
    if (qr) qr.addEventListener('toggle', () => {
        if (!qr.open) return;
        const box = diary.querySelector('#fd-qr-code');
        if (box.dataset.ready) return;
        box.textContent = '';
        try {
            new QRCode(box, {
                text: diary.querySelector('#fd-upi-link').getAttribute('href'),
                width: 190, height: 190, correctLevel: QRCode.CorrectLevel.M
            });
            box.dataset.ready = 'true';
        } catch (error) {
            box.textContent = 'QR लोड नहीं हुआ। ऊपर UPI ऐप खोलें या नीचे UPI ID कॉपी करें।';
        }
    });
})();
</script>
<?php require_once __DIR__ . '/bottom_nav.php'; ?>
<script src="/student/global-language.js"></script>
</body>
</html>
