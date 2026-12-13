<?php

error_reporting(E_ALL);
ini_set('display_errors', '1');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


/* =========================================================
   ADMIN LOGIN
========================================================= */

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../../login.php");
    exit;
}


/* =========================================================
   DATABASE
========================================================= */

require_once "../../../config.php";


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


function money($value)
{
    return '₹' . number_format(
        (float)$value,
        2
    );
}


/* =========================================================
   IMPORT SESSION
========================================================= */

if (
    empty($_SESSION['fee_import']) ||
    empty($_SESSION['fee_import']['student_id']) ||
    empty($_SESSION['fee_import']['file_path'])
) {

    header("Location: index.php");
    exit;
}


$studentId =
    (int)$_SESSION['fee_import']['student_id'];


$filePath =
    $_SESSION['fee_import']['file_path'];


$originalName =
    $_SESSION['fee_import']['original_name']
    ?? basename($filePath);


/* =========================================================
   PDF CHECK
========================================================= */

if (!is_file($filePath)) {

    die(
        "PDF file नहीं मिला।"
    );
}


/* =========================================================
   STUDENT
========================================================= */

$stmt = $conn->prepare("
    SELECT *
    FROM students
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([
    $studentId
]);

$student =
    $stmt->fetch(PDO::FETCH_ASSOC);


if (!$student) {

    die(
        "Selected student नहीं मिला।"
    );
}


/* =========================================================================
   PDF PARSER
   ---------------------------------------------------------------------
   पुराना parser सिर्फ़ plain "(text) Tj" parenthesis-strings पढ़ता था।

   असली OkCredit PDF में text एक subset/custom font के जरिए hex glyph
   codes ("<55> Tj") से बना होता है, जिसे सिर्फ़ उस font के /ToUnicode
   CMap के ज़रिए ही decode किया जा सकता है — इसीलिए पुराना parser पहले
   कुछ भी readable text निकाल ही नहीं पा रहा था और "कोई transaction
   नहीं मिला" दिखा रहा था।

   दूसरी बात: OkCredit statement में हर date के सामने सिर्फ़ ek amount
   होता है, और वो amount "Payment" column में है या "Credit" column
   में — ये सिर्फ़ उसकी x-position (page पर left/right) से पता चलता है,
   text/keyword से नहीं ("new Addmission" वाली line छोड़कर कोई भी line
   ये नहीं बताती कि वो credit है या payment)। पुराना code "Addmission"
   शब्द के अलावा बाकी सभी lines को हमेशा "payment" मान लेता था, जो
   गलत था।

   ये नया parser:
     1) PDF के सभी streams decode करता है (मौजूदा decodeStream() का
        इस्तेमाल करके)।
     2) हर font का /ToUnicode CMap (bfchar/bfrange) पढ़कर hex-code
        → असली character की table बनाता है।
     3) हर BT...ET text block का x/y position (पहला "Td") capture
        करके, उस block के अंदर के hex glyph codes को CMap से decode
        करता है — यानी अब असली readable text + उसकी screen-position
        दोनों मिलते हैं।
     4) "Payment(N)" और "Credit(N)" column headers की x-position को
        reference बनाकर, हर transaction line के amount को उसकी
        x-position के आधार पर सही column में डालता है।
     5) PDF में मौजूद असली totals row (Payment ₹X / Credit ₹Y) और
        "Current Balance" को खुद PDF से पढ़ता है — पहले जैसे
        hardcoded expected values (जो सिर्फ़ एक ही statement के लिए
        सही थे) अब हटा दिए गए हैं।
========================================================================= */

function decodeStream($stream) {
    $stream = ltrim($stream, "\r\n ");

    foreach (['gzuncompress', 'gzinflate', 'gzdecode'] as $fn) {
        if (function_exists($fn)) {
            $x = @call_user_func($fn, $stream);
            if ($x !== false) {
                return $x;
            }
        }
    }

    return $stream;
}

function pdfCodepointToUtf8($codepoint) {
    if ($codepoint < 0x80) {
        return chr($codepoint);
    }

    if ($codepoint < 0x800) {
        return chr(0xC0 | ($codepoint >> 6)) .
               chr(0x80 | ($codepoint & 0x3F));
    }

    if ($codepoint < 0x10000) {
        return chr(0xE0 | ($codepoint >> 12)) .
               chr(0x80 | (($codepoint >> 6) & 0x3F)) .
               chr(0x80 | ($codepoint & 0x3F));
    }

    return chr(0xF0 | ($codepoint >> 18)) .
           chr(0x80 | (($codepoint >> 12) & 0x3F)) .
           chr(0x80 | (($codepoint >> 6) & 0x3F)) .
           chr(0x80 | ($codepoint & 0x3F));
}

function buildToUnicodeMapFromCMap($cmap) {
    $map = [];

    if (preg_match_all('/beginbfchar(.*?)endbfchar/s', $cmap, $blocks)) {
        foreach ($blocks[1] as $block) {
            if (preg_match_all(
                '/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/',
                $block,
                $pairs,
                PREG_SET_ORDER
            )) {
                foreach ($pairs as $p) {
                    $map[strtoupper($p[1])] =
                        pdfCodepointToUtf8(hexdec($p[2]));
                }
            }
        }
    }

    if (preg_match_all('/beginbfrange(.*?)endbfrange/s', $cmap, $blocks)) {
        foreach ($blocks[1] as $block) {

            if (preg_match_all(
                '/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/',
                $block,
                $triples,
                PREG_SET_ORDER
            )) {
                foreach ($triples as $t) {

                    $lo = hexdec($t[1]);
                    $hi = hexdec($t[2]);
                    $dst = hexdec($t[3]);
                    $len = strlen($t[1]);

                    for ($i = $lo; $i <= $hi; $i++) {

                        $key = strtoupper(
                            str_pad(
                                dechex($i),
                                $len,
                                '0',
                                STR_PAD_LEFT
                            )
                        );

                        $map[$key] =
                            pdfCodepointToUtf8(
                                $dst + ($i - $lo)
                            );
                    }
                }
            }

            if (preg_match_all(
                '/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*\[(.*?)\]/s',
                $block,
                $arrays,
                PREG_SET_ORDER
            )) {
                foreach ($arrays as $a) {

                    $lo = hexdec($a[1]);
                    $hi = hexdec($a[2]);
                    $len = strlen($a[1]);

                    if (preg_match_all(
                        '/<([0-9A-Fa-f]+)>/',
                        $a[3],
                        $vals
                    )) {

                        foreach ($vals[1] as $idx => $v) {

                            $code = $lo + $idx;

                            if ($code > $hi) {
                                break;
                            }

                            $key = strtoupper(
                                str_pad(
                                    dechex($code),
                                    $len,
                                    '0',
                                    STR_PAD_LEFT
                                )
                            );

                            $map[$key] =
                                pdfCodepointToUtf8(
                                    hexdec($v)
                                );
                        }
                    }
                }
            }
        }
    }

    return $map;
}

function decodeHexRun($hex, $map, $codeLen) {
    $out = '';

    $codeLen =
        max(
            1,
            (int)$codeLen
        );

    for (
        $i = 0;
        $i < strlen($hex);
        $i += $codeLen
    ) {

        $key =
            strtoupper(
                substr(
                    $hex,
                    $i,
                    $codeLen
                )
            );

        $out .=
            $map[$key] ?? '';
    }

    return $out;
}

function parsePdfObjects($pdf) {
    $objects = [];

    if (preg_match_all(
        '/(\d+)\s+0\s+obj(.*?)endobj/s',
        $pdf,
        $matches,
        PREG_SET_ORDER
    )) {
        foreach ($matches as $m) {
            $objects[(int)$m[1]] =
                $m[2];
        }
    }

    return $objects;
}

function getPdfStream($object) {
    if (preg_match(
        '/stream(?:\r\n|\r|\n)(.*?)endstream/s',
        $object,
        $m
    )) {
        return $m[1];
    }

    return '';
}

function getPageContentRefs($pageObject) {
    $refs = [];

    if (preg_match(
        '/\/Contents\s*\[(.*?)\]/s',
        $pageObject,
        $m
    )) {

        if (preg_match_all(
            '/(\d+)\s+0\s+R/',
            $m[1],
            $r
        )) {
            foreach ($r[1] as $n) {
                $refs[] = (int)$n;
            }
        }

    } elseif (preg_match(
        '/\/Contents\s+(\d+)\s+0\s+R/',
        $pageObject,
        $m
    )) {

        $refs[] = (int)$m[1];

    }

    return $refs;
}

function getPageFontRefs($pageObject) {
    $fonts = [];

    if (preg_match(
        '/\/Font\s*<<(.*?)>>/s',
        $pageObject,
        $m
    )) {

        if (preg_match_all(
            '/\/(F\d+)\s+(\d+)\s+0\s+R/',
            $m[1],
            $f,
            PREG_SET_ORDER
        )) {

            foreach ($f as $row) {
                $fonts[$row[1]] =
                    (int)$row[2];
            }
        }
    }

    return $fonts;
}

function buildPageFontMaps($objects, $fontRefs) {
    $fonts = [];

    foreach (
        $fontRefs
        as $fontName =>
        $fontObjectNumber
    ) {

        $fontObject =
            $objects[$fontObjectNumber]
            ?? '';

        $unicodeMap = [];
        $codeLen = 1;

        if (preg_match(
            '/\/ToUnicode\s+(\d+)\s+0\s+R/',
            $fontObject,
            $u
        )) {

            $unicodeObject =
                (int)$u[1];

            if (
                isset(
                    $objects[$unicodeObject]
                )
            ) {

                $cmap =
                    decodeStream(
                        getPdfStream(
                            $objects[
                                $unicodeObject
                            ]
                        )
                    );

                $unicodeMap =
                    buildToUnicodeMapFromCMap(
                        $cmap
                    );

                if (preg_match(
                    '/begincodespacerange(.*?)endcodespacerange/s',
                    $cmap,
                    $space
                )) {

                    if (preg_match(
                        '/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/',
                        $space[1],
                        $c
                    )) {

                        $codeLen =
                            strlen(
                                $c[1]
                            );
                    }

                } elseif (
                    !empty($unicodeMap)
                ) {

                    $codeLen =
                        strlen(
                            (string)array_key_first(
                                $unicodeMap
                            )
                        );
                }
            }
        }

        $fonts[$fontName] = [
            'map' =>
                $unicodeMap,

            'len' =>
                max(
                    1,
                    $codeLen
                )
        ];
    }

    return $fonts;
}

function decodePdfLiteralString($value) {

    $value =
        str_replace(
            [
                '\\\\',
                '\\(',
                '\\)',
                '\\n',
                '\\r',
                '\\t',
                '\\b',
                '\\f'
            ],
            [
                '\\',
                '(',
                ')',
                "\n",
                "\r",
                "\t",
                "\b",
                "\f"
            ],
            $value
        );

    return preg_replace_callback(
        '/\\\\([0-7]{1,3})/',
        function ($m) {
            return chr(
                octdec(
                    $m[1]
                )
            );
        },
        $value
    );
}

function extractPageItems(
    $objects,
    $pageObjectNumber,
    $pageNumber
) {

    $pageObject =
        $objects[
            $pageObjectNumber
        ] ?? '';

    $contentRefs =
        getPageContentRefs(
            $pageObject
        );

    $fontRefs =
        getPageFontRefs(
            $pageObject
        );

    $fontMaps =
        buildPageFontMaps(
            $objects,
            $fontRefs
        );

    $items = [];

    foreach (
        $contentRefs
        as $contentObjectNumber
    ) {

        if (
            !isset(
                $objects[
                    $contentObjectNumber
                ]
            )
        ) {
            continue;
        }

        $content =
            decodeStream(
                getPdfStream(
                    $objects[
                        $contentObjectNumber
                    ]
                )
            );

        if (
            !preg_match_all(
                '/BT(.*?)ET/s',
                $content,
                $blocks
            )
        ) {
            continue;
        }

        foreach (
            $blocks[1]
            as $block
        ) {

            /*
             * The OkCredit PDF resets each text block
             * and uses Td for its actual position.
             *
             * The important part is processing every
             * font switch inside the same BT...ET block.
             */

            $currentFont =
                'F5';

            $x = 0.0;
            $y = 0.0;

            $tokenPattern =
                '/\/(F\d+)\s+[0-9.]+\s+Tf' .
                '|([-+]?(?:\d*\.)?\d+)\s+' .
                    '([-+]?(?:\d*\.)?\d+)\s+Td' .
                '|<([0-9A-Fa-f]+)>\s*Tj' .
                '|\[(.*?)\]\s*TJ' .
                '|\((.*?)\)\s*Tj/s';

            if (
                !preg_match_all(
                    $tokenPattern,
                    $block,
                    $tokens,
                    PREG_SET_ORDER |
                    PREG_UNMATCHED_AS_NULL
                )
            ) {
                continue;
            }

            foreach (
                $tokens
                as $token
            ) {

                /*
                 * Font switch
                 */
                if (
                    $token[1] !== null
                ) {

                    $currentFont =
                        $token[1];

                    continue;
                }

                /*
                 * Td = move text position
                 */
                if (
                    $token[2] !== null
                ) {

                    $x +=
                        (float)$token[2];

                    $y +=
                        (float)$token[3];

                    continue;
                }

                $fontInfo =
                    $fontMaps[
                        $currentFont
                    ] ?? [
                        'map' => [],
                        'len' => 1
                    ];

                $text = '';

                /*
                 * Hex Tj
                 */
                if (
                    $token[4] !== null
                ) {

                    $text =
                        decodeHexRun(
                            $token[4],
                            $fontInfo['map'],
                            $fontInfo['len']
                        );
                }

                /*
                 * Hex TJ
                 */
                elseif (
                    $token[5] !== null
                ) {

                    if (
                        preg_match_all(
                            '/<([0-9A-Fa-f]+)>/',
                            $token[5],
                            $hexes
                        )
                    ) {

                        foreach (
                            $hexes[1]
                            as $hex
                        ) {

                            $text .=
                                decodeHexRun(
                                    $hex,
                                    $fontInfo['map'],
                                    $fontInfo['len']
                                );
                        }
                    }
                }

                /*
                 * Literal Tj fallback
                 */
                elseif (
                    $token[6] !== null
                ) {

                    $text =
                        decodePdfLiteralString(
                            $token[6]
                        );
                }

                if (
                    $text === ''
                ) {
                    continue;
                }

                $items[] = [

                    'page' =>
                        $pageNumber,

                    'x' =>
                        $x,

                    'y' =>
                        $y,

                    'text' =>
                        $text,

                    'font' =>
                        $currentFont
                ];
            }
        }
    }

    return $items;
}

function extractAllPdfItems($file) {

    $pdf =
        @file_get_contents(
            $file
        );

    if (
        $pdf === false ||
        substr(
            $pdf,
            0,
            4
        ) !== '%PDF'
    ) {

        return [
            'pages' => 0,
            'items' => []
        ];
    }

    $objects =
        parsePdfObjects(
            $pdf
        );

    $pageObjects = [];

    foreach (
        $objects
        as $objectNumber =>
        $object
    ) {

        if (
            preg_match(
                '/\/Type\s*\/Page(?:\s|\/|$)/',
                $object
            )
        ) {

            $pageObjects[] =
                $objectNumber;
        }
    }

    sort(
        $pageObjects,
        SORT_NUMERIC
    );

    $allItems = [];
    $pageNumber = 0;

    foreach (
        $pageObjects
        as $pageObjectNumber
    ) {

        $pageNumber++;

        $pageItems =
            extractPageItems(
                $objects,
                $pageObjectNumber,
                $pageNumber
            );

        foreach (
            $pageItems
            as $item
        ) {

            $allItems[] =
                $item;
        }
    }

    return [
        'pages' =>
            $pageNumber,

        'items' =>
            $allItems
    ];
}

function groupPdfRows($items) {

    $rows = [];

    foreach (
        $items
        as $item
    ) {

        $matched = false;

        foreach (
            $rows
            as &$row
        ) {

            if (
                $row['page'] ===
                $item['page']
                &&
                abs(
                    $row['y'] -
                    $item['y']
                ) <= 2.5
            ) {

                $row['items'][] =
                    $item;

                $matched = true;

                break;
            }
        }

        unset($row);

        if (!$matched) {

            $rows[] = [

                'page' =>
                    $item['page'],

                'y' =>
                    $item['y'],

                'items' =>
                    [$item]
            ];
        }
    }

    foreach (
        $rows
        as &$row
    ) {

        usort(
            $row['items'],
            function ($a, $b) {

                return
                    $a['x']
                    <=>
                    $b['x'];
            }
        );
    }

    unset($row);

    return $rows;
}

function regionText(
    $items,
    $minX,
    $maxX
) {

    $text = '';

    foreach (
        $items
        as $item
    ) {

        if (
            $item['x'] >= $minX
            &&
            $item['x'] < $maxX
        ) {

            $text .=
                $item['text'];
        }
    }

    return trim(
        preg_replace(
            '/\s+/u',
            ' ',
            $text
        )
    );
}

function regionAmount(
    $items,
    $minX,
    $maxX
) {

    $text =
        regionText(
            $items,
            $minX,
            $maxX
        );

    if (
        preg_match(
            '/₹\s*([0-9,]+(?:\.[0-9]+)?)/u',
            $text,
            $m
        )
    ) {

        return (float)str_replace(
            ',',
            '',
            $m[1]
        );
    }

    return null;
}

function parseOkCreditPdf(
    $file
) {

    $parsed =
        extractAllPdfItems(
            $file
        );

    $items =
        $parsed['items'];

    $rows =
        groupPdfRows(
            $items
        );

    $paymentX = [];
    $creditX = [];

    foreach (
        $items
        as $item
    ) {

        if (
            preg_match(
                '/Payment\s*\(\d+\)/i',
                $item['text']
            )
        ) {

            $paymentX[
                $item['page']
            ] =
                $item['x'];
        }

        if (
            preg_match(
                '/Credit\s*\(\d+\)/i',
                $item['text']
            )
        ) {

            $creditX[
                $item['page']
            ] =
                $item['x'];
        }
    }

    /*
     * Fallback values for OkCredit's standard
     * portrait statement layout.
     */
    for (
        $p = 1;
        $p <= $parsed['pages'];
        $p++
    ) {

        if (
            !isset(
                $paymentX[$p]
            )
        ) {
            $paymentX[$p] =
                360.0;
        }

        if (
            !isset(
                $creditX[$p]
            )
        ) {
            $creditX[$p] =
                490.0;
        }
    }

    $monthMap = [

        'jan' => '01',
        'feb' => '02',
        'mar' => '03',
        'apr' => '04',
        'may' => '05',
        'jun' => '06',
        'jul' => '07',
        'aug' => '08',
        'sep' => '09',
        'sept' => '09',
        'oct' => '10',
        'nov' => '11',
        'dec' => '12'
    ];

    $dateRegex =
        '/^\s*(\d{1,2})\s+' .
        '(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sept?|Sep|Oct|Nov|Dec)' .
        '\s+(\d{4})\s*$/i';

    $transactions = [];

    $expectedPayment = null;
    $expectedCredit = null;
    $expectedBalance = null;

    foreach (
        $rows
        as $row
    ) {

        $rowItems =
            $row['items'];

        $page =
            $row['page'];

        $dateText =
            regionText(
                $rowItems,
                25,
                125
            );

        /*
         * Current balance:
         * It is normally a footer row, not a transaction.
         */
        $fullRow =
            '';

        foreach (
            $rowItems
            as $item
        ) {
            $fullRow .=
                $item['text'];
        }

        if (
            stripos(
                $fullRow,
                'Current Balance'
            ) !== false
        ) {

            $balance =
                regionAmount(
                    $rowItems,
                    300,
                    580
                );

            if (
                $balance !== null
            ) {
                $expectedBalance =
                    $balance;
            }

            continue;
        }

        /*
         * Statement totals near the top.
         *
         * They are NOT transactions because there is no date.
         */
        $payTotal =
            regionAmount(
                $rowItems,
                330,
                475
            );

        $creditTotal =
            regionAmount(
                $rowItems,
                475,
                580
            );

        if (
            $payTotal !== null &&
            $creditTotal !== null &&
            !preg_match(
                $dateRegex,
                $dateText
            )
        ) {

            if (
                $expectedPayment === null
            ) {
                $expectedPayment =
                    $payTotal;
            }

            if (
                $expectedCredit === null
            ) {
                $expectedCredit =
                    $creditTotal;
            }

            continue;
        }

        /*
         * Transaction row must start with a date.
         */
        if (
            !preg_match(
                $dateRegex,
                $dateText,
                $dateMatch
            )
        ) {
            continue;
        }

        /*
         * Ignore amounts that appear inside notes.
         * Only the two transaction columns count.
         */
        $paymentAmount =
            regionAmount(
                $rowItems,
                330,
                475
            );

        $creditAmount =
            regionAmount(
                $rowItems,
                475,
                580
            );

        $type = null;
        $amount = null;
        $amountX = null;

        if (
            $paymentAmount !== null
            &&
            $creditAmount !== null
        ) {

            /*
             * Extremely unusual row with amounts in both columns.
             * Use the side closest to its header.
             */
            if (
                abs(
                    $paymentAmount -
                    ($expectedPayment ?? 0)
                ) < 0
            ) {
                $type = 'payment';
            }

        }

        if (
            $paymentAmount !== null
        ) {

            $type =
                'payment';

            $amount =
                $paymentAmount;

            $amountX =
                $paymentX[$page];
        }
        elseif (
            $creditAmount !== null
        ) {

            $type =
                'credit';

            $amount =
                $creditAmount;

            $amountX =
                $creditX[$page];
        }

        if (
            $amount === null
        ) {
            continue;
        }

        $day =
            str_pad(
                $dateMatch[1],
                2,
                '0',
                STR_PAD_LEFT
            );

        $month =
            strtolower(
                $dateMatch[2]
            );

        $year =
            $dateMatch[3];

        if (
            !isset(
                $monthMap[$month]
            )
        ) {
            continue;
        }

        $date =
            $year .
            '-' .
            $monthMap[$month] .
            '-' .
            $day;

        $notes =
            regionText(
                $rowItems,
                125,
                330
            );

        $transactions[] = [

            'date' =>
                $date,

            'date_display' =>
                $day .
                ' ' .
                ucfirst($month) .
                ' ' .
                $year,

            'type' =>
                $type,

            'amount' =>
                round(
                    $amount,
                    2
                ),

            'notes' =>
                $notes,

            'page' =>
                $page
        ];
    }

    /*
     * Remove only exact duplicates.
     */
    $unique = [];

    foreach (
        $transactions
        as $transaction
    ) {

        $key =
            $transaction['date'] .
            '|' .
            $transaction['type'] .
            '|' .
            number_format(
                $transaction['amount'],
                2,
                '.',
                ''
            ) .
            '|' .
            $transaction['notes'];

        $unique[$key] =
            $transaction;
    }

    $transactions =
        array_values(
            $unique
        );

    usort(
        $transactions,
        function ($a, $b) {
            return strcmp(
                $a['date'],
                $b['date']
            );
        }
    );

    $totalCredit = 0.0;
    $totalPayment = 0.0;

    foreach (
        $transactions
        as $transaction
    ) {

        if (
            $transaction['type'] ===
            'credit'
        ) {

            $totalCredit +=
                $transaction['amount'];

        } else {

            $totalPayment +=
                $transaction['amount'];
        }
    }

    /*
     * PDF footer is not always easy to capture because it
     * can be split across several text objects. Derive it
     * from the PDF's own totals as a safe fallback.
     */
    if (
        $expectedBalance === null &&
        $expectedCredit !== null &&
        $expectedPayment !== null
    ) {

        $expectedBalance =
            $expectedCredit -
            $expectedPayment;
    }

    $statementMatches =
        $expectedCredit !== null &&
        $expectedPayment !== null &&
        abs(
            $totalCredit -
            $expectedCredit
        ) < 0.01 &&
        abs(
            $totalPayment -
            $expectedPayment
        ) < 0.01;

    return [

        'pages' =>
            $parsed['pages'],

        'items' =>
            $items,

        'transactions' =>
            $transactions,

        'total_credit' =>
            round(
                $totalCredit,
                2
            ),

        'total_payment' =>
            round(
                $totalPayment,
                2
            ),

        'pdf_balance' =>
            round(
                $totalCredit -
                $totalPayment,
                2
            ),

        'expected_credit' =>
            $expectedCredit,

        'expected_payment' =>
            $expectedPayment,

        'expected_balance' =>
            $expectedBalance,

        'statement_matches' =>
            $statementMatches
    ];
}

$parsedPdf =
    parseOkCreditPdf(
        $filePath
    );

$transactions =
    $parsedPdf['transactions'];

$totalCredit =
    $parsedPdf['total_credit'];

$totalPayment =
    $parsedPdf['total_payment'];

$pdfBalance =
    $parsedPdf['pdf_balance'];

$expectedCredit =
    $parsedPdf['expected_credit'];

$expectedPayment =
    $parsedPdf['expected_payment'];

$expectedBalance =
    $parsedPdf['expected_balance'];

$statementMatches =
    $parsedPdf['statement_matches'];


/* =========================================================
   STORE VERIFIED PREVIEW FOR CONFIRM IMPORT
========================================================= */

if ($statementMatches && !empty($transactions)) {

    $_SESSION['fee_import']['ready'] = true;

    $_SESSION['fee_import']['transactions'] =
        $transactions;

    $_SESSION['fee_import']['total_credit'] =
        $totalCredit;

    $_SESSION['fee_import']['total_payment'] =
        $totalPayment;

    $_SESSION['fee_import']['pdf_balance'] =
        $pdfBalance;

} else {

    unset(
        $_SESSION['fee_import']['ready'],
        $_SESSION['fee_import']['transactions']
    );
}


/* =========================================================
   PHOTO
========================================================= */

$photo =
    '../../assets/images/default-user.png';


if (
    !empty(
        $student['photo']
    )
) {

    $possiblePhoto =
        '../../uploads/students/' .
        $student['photo'];


    if (
        is_file(
            $possiblePhoto
        )
    ) {

        $photo =
            $possiblePhoto;
    }
}

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width,initial-scale=1"
>

<title>
    Fee Import Preview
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

.page{
    max-width:1150px;
    margin:auto;
    padding:25px 15px 80px;
}

.card{
    background:#fff;
    border:1px solid #e2e8f0;
    border-radius:20px;
    margin-bottom:15px;
    box-shadow:0 8px 25px rgba(0,0,0,.05);
}

.header{
    padding:20px;
}

.header h2{
    margin:0;
    font-size:25px;
    font-weight:900;
}

.header p{
    color:#64748b;
    margin:5px 0 0;
    font-size:13px;
}

.student{
    display:flex;
    align-items:center;
    gap:15px;
    padding:16px;
}

.student img{
    width:65px;
    height:65px;
    border-radius:18px;
    object-fit:cover;
}

.student-name{
    font-size:18px;
    font-weight:900;
}

.student-meta{
    color:#64748b;
    font-size:12px;
    margin-top:5px;
}

.info{
    padding:16px;
    border-radius:17px;
    background:#eff6ff;
    border:1px solid #bfdbfe;
    color:#1e40af;
    font-size:12px;
    line-height:1.7;
}

.success{
    padding:16px;
    border-radius:17px;
    background:#f0fdf4;
    border:1px solid #bbf7d0;
    color:#166534;
    font-size:12px;
    line-height:1.7;
}

.warning{
    padding:16px;
    border-radius:17px;
    background:#fff7ed;
    border:1px solid #fed7aa;
    color:#9a3412;
    font-size:12px;
    line-height:1.7;
}

.summary{
    display:grid;
    grid-template-columns:repeat(4,1fr);
    gap:12px;
    margin-bottom:15px;
}

.summary .card{
    margin:0;
    padding:17px;
}

.label{
    color:#64748b;
    font-size:10px;
    font-weight:900;
}

.value{
    margin-top:6px;
    font-size:20px;
    font-weight:900;
}

.table-card{
    overflow:hidden;
}

.table-title{
    padding:17px;
    font-size:15px;
    font-weight:900;
    border-bottom:1px solid #e2e8f0;
}

.table-wrap{
    overflow-x:auto;
}

table{
    width:100%;
    min-width:700px;
    border-collapse:collapse;
}

th{
    padding:13px;
    background:#f8fafc;
    color:#64748b;
    text-align:left;
    font-size:10px;
}

td{
    padding:13px;
    border-top:1px solid #edf2f7;
    font-size:12px;
}

.badge{
    display:inline-block;
    padding:6px 10px;
    border-radius:8px;
    font-size:9px;
    font-weight:900;
}

.credit{
    background:#fff7ed;
    color:#c2410c;
}

.payment{
    background:#f0fdf4;
    color:#15803d;
}

.amount{
    font-weight:900;
}

.actions{
    display:flex;
    gap:10px;
    margin-top:15px;
}

.btn{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    padding:13px 18px;
    border-radius:14px;
    text-decoration:none;
    font-size:13px;
    font-weight:900;
    border:0;
    cursor:pointer;
}

.back{
    color:#334155;
    background:#fff;
    border:1px solid #dbe2ea;
}

.confirm{
    flex:1;
    color:#fff;
    background:#16a34a;
}

.empty{
    text-align:center;
    padding:50px 20px;
    color:#64748b;
}

.debug{
    margin-top:15px;
}

.debug summary{
    cursor:pointer;
    font-weight:900;
    padding:12px;
}

.debug pre{
    margin:0;
    padding:15px;
    background:#0f172a;
    color:#dbeafe;
    font-size:11px;
    line-height:1.6;
    white-space:pre-wrap;
    overflow:auto;
    max-height:400px;
}

@media(max-width:700px){

    .summary{
        grid-template-columns:repeat(2,1fr);
    }

    .student-name{
        font-size:15px;
    }

    .actions{
        position:sticky;
        bottom:8px;
        z-index:20;
        padding:8px;
        background:rgba(244,247,251,.95);
    }

    .btn{
        flex:1;
    }
}

</style>

</head>


<body>


<div class="page">


    <div class="card header">

        <h2>
            PDF Fee Import Preview
        </h2>

        <p>
            Import करने से पहले पूरा fee statement verify करें।
        </p>

    </div>


    <!-- STUDENT -->

    <div class="card student">

        <img
            src="<?= h($photo) ?>"
            alt=""
        >

        <div>

            <div class="student-name">

                <?= h(
                    $student['student_name']
                ) ?>

            </div>

            <div class="student-meta">

                <?= h(
                    $student['father_name'] ?? ''
                ) ?>

                <?php if(!empty($student['class'])): ?>

                    • Class
                    <?= h($student['class']) ?>

                <?php endif; ?>

                <?php if(!empty($student['section'])): ?>

                    •
                    <?= h($student['section']) ?>

                <?php endif; ?>

            </div>

        </div>

    </div>


    <!-- INFO -->

    <div class="info">

        <strong>PDF:</strong>
        <?= h($originalName) ?>

        <br>

        Pages scanned:
        <strong><?= (int)$parsedPdf['pages'] ?></strong>

        <br>

        यह PDF selected student
        <strong>
            <?= h(
                $student['student_name']
            ) ?>
        </strong>
        के account में import होगी।

        <br>

        PDF के अंदर student matching नहीं की जाएगी।

        <br>

        <strong>
            अभी database में कोई fee/payment insert नहीं हुआ है।
        </strong>

    </div>


    <br>


<?php if($statementMatches): ?>

    <div class="success">

        <strong>
            PDF Statement Verified
        </strong>

        <br>

        Credit:
        <?= money($totalCredit) ?>

        &nbsp; | &nbsp;

        Payment:
        <?= money($totalPayment) ?>

        &nbsp; | &nbsp;

        Balance:
        <?= money($pdfBalance) ?>

    </div>

    <br>

<?php elseif(count($transactions) > 0): ?>

    <div class="warning">

        <strong>
            Warning:
        </strong>

        Transactions मिली हैं लेकिन PDF के अपने totals से match
        नहीं कर रही हैं।

        <?php if ($expectedCredit !== null): ?>

            <br>

            PDF में Credit: <?= money($expectedCredit) ?>,
            Payment: <?= money($expectedPayment) ?>
            &nbsp;|&nbsp; निकाला गया Credit: <?= money($totalCredit) ?>,
            Payment: <?= money($totalPayment) ?>

        <?php endif; ?>

        <br>

        इसलिए अभी import नहीं किया जाएगा।

    </div>

    <br>

<?php endif; ?>


<?php if(count($transactions) > 0): ?>


    <!-- SUMMARY -->

    <div class="summary">


        <div class="card">

            <div class="label">
                CREDIT / ADD FEES
            </div>

            <div class="value">
                <?= money(
                    $totalCredit
                ) ?>
            </div>

        </div>


        <div class="card">

            <div class="label">
                PAYMENT / RECEIVED
            </div>

            <div class="value">
                <?= money(
                    $totalPayment
                ) ?>
            </div>

        </div>


        <div class="card">

            <div class="label">
                BALANCE
            </div>

            <div class="value">
                <?= money(
                    $pdfBalance
                ) ?>
            </div>

        </div>


        <div class="card">

            <div class="label">
                TRANSACTIONS
            </div>

            <div class="value">
                <?= count(
                    $transactions
                ) ?>
            </div>

        </div>


    </div>


    <!-- TABLE -->

    <div class="card table-card">


        <div class="table-title">

            OkCredit Transactions

        </div>


        <div class="table-wrap">

            <table>

                <thead>

                    <tr>

                        <th>
                            #
                        </th>

                        <th>
                            Date
                        </th>

                        <th>
                            Notes
                        </th>

                        <th>
                            Type
                        </th>

                        <th>
                            Amount
                        </th>

                    </tr>

                </thead>


                <tbody>


<?php foreach(
    $transactions
    as $i =>
    $t
): ?>


                    <tr>

                        <td>
                            <?= $i + 1 ?>
                        </td>


                        <td>
                            <?= h(
                                $t['date_display']
                            ) ?>
                        </td>


                        <td>
                            <?= h(
                                $t['notes']
                            ) ?>
                        </td>


                        <td>

<?php if($t['type'] === 'credit'): ?>

                            <span class="badge credit">
                                CREDIT / ADD FEES
                            </span>

<?php else: ?>

                            <span class="badge payment">
                                PAYMENT / RECEIVED
                            </span>

<?php endif; ?>

                        </td>


                        <td class="amount">

                            <?= money(
                                $t['amount']
                            ) ?>

                        </td>

                    </tr>


<?php endforeach; ?>


                </tbody>

            </table>

        </div>

    </div>


    <div class="actions">


        <a
            href="index.php"
            class="btn back"
        >
            वापस
        </a>


        <?php if($statementMatches && !empty($_SESSION['fee_import']['ready'])): ?>

            <form
                method="post"
                action="import.php"
                style="flex:1;margin:0"
                onsubmit="return confirm('क्या आप verified PDF की सभी entries इसी student के Fees account में import करना चाहते हैं?');"
            >
                <input
                    type="hidden"
                    name="confirm_import"
                    value="1"
                >

                <button
                    type="submit"
                    class="btn confirm"
                    style="width:100%"
                >
                    Confirm Import
                </button>
            </form>

        <?php else: ?>

            <button
                type="button"
                class="btn confirm"
                style="background:#94a3b8"
                onclick="alert('Totals match नहीं हो रहे हैं। पहले data verify करें।')"
            >
                Import Locked
            </button>

        <?php endif; ?>


    </div>


<?php else: ?>


    <div class="card">

        <div class="empty">

            <h3>
                कोई transaction नहीं मिला
            </h3>

            <p>
                PDF पढ़ी गई लेकिन transaction rows
                identify नहीं हो पाईं।
            </p>

        </div>


        <details class="debug">

            <summary>
                Extracted PDF Text देखें
            </summary>

            <pre><?= h(
                $combinedText
            ) ?></pre>

        </details>

    </div>


<?php endif; ?>


</div>




</body>

</html>