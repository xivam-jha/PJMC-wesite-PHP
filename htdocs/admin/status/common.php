<?php
declare(strict_types=1);

defined('PJ3') || exit;

ini_set('display_errors','0');

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

header("Permissions-Policy: camera=(), microphone=(), geolocation=()");

header("Content-Security-Policy: default-src 'none'; base-uri 'none'; script-src 'self'; style-src 'self'; img-src 'self' blob: https://*.supabase.co; media-src blob: https://*.supabase.co; connect-src 'self' https://*.supabase.co; form-action 'self'; frame-ancestors 'none'");

function encode3(mixed $value): string {
    return json_encode(
        $value,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES |
        JSON_THROW_ON_ERROR
    );
}

function decode3(string $s): mixed {
    return json_decode($s,true,64,JSON_THROW_ON_ERROR);
}

function reply3(array $a,int $code=200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo encode3($a);
    exit;
}

function check3(
    bool $ok,
    string $why='कृपया इनपुट जाँचें।'
): void {
    if (!$ok) {
        throw new DomainException($why);
    }
}

function num3(
    mixed $v,
    int $min=1,
    int $max=PHP_INT_MAX
): int {
    check3(is_int($v)||is_string($v));

    $n=filter_var($v,FILTER_VALIDATE_INT);

    check3($n!==false && $n>=$min && $n<=$max);

    return $n;
}

function field3(
    string $key,
    string $fallback=''
): string {

    $v=$_POST[$key]??$fallback;

    check3(
        is_string($v) &&
        mb_check_encoding($v,'UTF-8') &&
        !str_contains($v,"\0")
    );

    return trim($v);
}

function q3(
    string $sql,
    array $p=[]
): PDOStatement {

    global $conn;

    $s=$conn->prepare($sql);
    $s->execute($p);

    return $s;
}

function tx3(callable $work): mixed {

    global $conn;

    $conn->beginTransaction();

    try {

        $control=q3(
            'SELECT * FROM pj3_control
             WHERE singleton=1 FOR UPDATE'
        )->fetch();

        if (!$control) {
            throw new RuntimeException();
        }

        $value=$work($control);

        $conn->commit();

        return $value;

    } catch(Throwable $e) {

        if($conn->inTransaction()) {
            $conn->rollBack();
        }

        throw $e;
    }
}

function sameSite3(): void {

    global $cfg;

    if (
        $_SERVER['REQUEST_METHOD']!=='POST' ||
        ($_SERVER['HTTP_ORIGIN']??'')!==$cfg['origin'] ||
        ($_SERVER['HTTP_X_PJMC']??'')!=='3'
    ) {
        reply3(['error'=>'origin'],403);
    }
}

function db3(): PDO {

    // Suppress the existing config's die(message)
    // even on a failed connection.

    $ready=false;

    ob_start(
        static function($s)use(&$ready){
            return $ready?$s:'Service unavailable';
        }
    );

    http_response_code(503);

    require dirname(__DIR__,2).'/config.php';

    if(
        !isset($conn) ||
        !($conn instanceof PDO)
    ) {
        throw new RuntimeException();
    }

    $conn->setAttribute(
        PDO::ATTR_EMULATE_PREPARES,
        false
    );

    $conn->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    $conn->setAttribute(
        PDO::ATTR_DEFAULT_FETCH_MODE,
        PDO::FETCH_ASSOC
    );

    $ready=true;

    ob_end_clean();

    http_response_code(200);

    return $conn;
}

function remote3(
    string $url,
    string $method,
    array $headers,
    ?string $body=null,
    int $limit=1048576
): array {

    $h=curl_init($url);

    $data='';

    $opts=[

        CURLOPT_CUSTOMREQUEST=>$method,

        CURLOPT_HTTPHEADER=>$headers,

        CURLOPT_FOLLOWLOCATION=>false,

        CURLOPT_CONNECTTIMEOUT=>5,

        CURLOPT_TIMEOUT=>22,

        CURLOPT_SSL_VERIFYPEER=>true,

        CURLOPT_SSL_VERIFYHOST=>2,

        CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,

        CURLOPT_WRITEFUNCTION=>
            static function($h,$piece)
            use(&$data,$limit){

                if(
                    strlen($data)+strlen($piece)>$limit
                ) {
                    return 0;
                }

                $data.=$piece;

                return strlen($piece);
            }
    ];

    if($body!==null) {
        $opts[CURLOPT_POSTFIELDS]=$body;
    }

    curl_setopt_array($h,$opts);

    if(curl_exec($h)===false) {
        throw new RuntimeException('transport');
    }

    return [
        curl_getinfo($h,CURLINFO_RESPONSE_CODE),
        $data
    ];
}

function sb3(
    string $path,
    string $method='POST',
    ?string $body=null,
    string $mime='application/json',
    int $limit=1048576
): array {

    global $cfg;

    $secret=$cfg['service'];

    if(
        !preg_match(
            '~^https://[a-z0-9]+\.supabase\.co$~D',
            $cfg['supabase']
        ) ||
        !preg_match(
            '/^(?:sb_secret_[A-Za-z0-9_-]{20,}|eyJ[A-Za-z0-9_.-]{77,})$/D',
            $secret
        )
    ) {
        throw new RuntimeException('settings');
    }

    $auth=["apikey: $secret"];

    if(!str_starts_with($secret,'sb_secret_')) {
        $auth[]="Authorization: Bearer $secret";
    }

    return remote3(
        $cfg['supabase'].$path,
        $method,
        [
            ...$auth,
            "Content-Type: $mime",
            'x-upsert: false',
            'Expect:'
        ],
        $body,
        $limit
    );
}

function rpc3(
    string $name,
    array $args=[]
): mixed {

    [$code,$value]=sb3(
        '/rest/v1/rpc/pj3_'.$name,
        'POST',
        encode3((object)$args)
    );

    if($code!==200) {
        throw new RuntimeException('rpc');
    }

    return decode3($value);
}

function admin3(): int {

    session_start();

    $id=(int)($_SESSION['admin_id']??0);

    if($id<1) {
        reply3(
            ['error'=>'पहले Admin login करें।'],
            401
        );
    }

    // Compatible with the existing PJMC admins table.
    // The status column is optional.

    $user=q3(
        'SELECT * FROM admins WHERE id=?',
        [$id]
    )->fetch();

    if(
        !$user ||
        (
            isset($user['status']) &&
            (int)$user['status']!==1
        ) ||
        !hash_equals(
            (string)$user['username'],
            (string)($_SESSION['admin_username']??'')
        )
    ) {
        reply3(
            ['error'=>'Admin session अमान्य है।'],
            403
        );
    }

    if(
        ($_SESSION['pj3_owner']??null)!==$id ||
        empty($_SESSION['pj3_csrf'])
    ) {
        $_SESSION['pj3_owner']=$id;

        $_SESSION['pj3_csrf']=
            bin2hex(random_bytes(32));
    }

    if($_SERVER['REQUEST_METHOD']==='POST') {

        sameSite3();

        if(
            !hash_equals(
                $_SESSION['pj3_csrf'],
                $_SERVER['HTTP_X_CSRF_TOKEN']??''
            )
        ) {
            reply3(
                ['error'=>'पेज दोबारा खोलें।'],
                403
            );
        }
    }

    session_write_close();

    return $id;
}

set_exception_handler(
    static function(Throwable $e){

        reply3(
            [
                'error'=>
                'सेवा उपलब्ध नहीं है। सेटिंग और डेटाबेस जाँचें।'
            ],
            503
        );
    }
);

$cfg=require __DIR__.'/settings.php';

if(
    !preg_match(
        '~^https://[a-zA-Z0-9.-]+$~D',
        $cfg['origin']
    ) ||
    'https://'.($_SERVER['HTTP_HOST']??'')!==$cfg['origin'] ||
    !in_array(
        strtolower($_SERVER['HTTPS']??''),
        ['1','on'],
        true
    )
) {
    reply3(
        ['error'=>'HTTPS और सही origin आवश्यक हैं।'],
        403
    );
}

$conn=db3();