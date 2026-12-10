<?php
declare(strict_types=1);

/* PJMC Status — Part 18G.3D.1: MP4 metadata verifier */
if (!defined('PJMC_STATUS_VIDEO_INTERNAL')) {
    http_response_code(403);
    exit;
}
require_once __DIR__ . '/status_video_storage.php';

const PVV_MAX_METADATA = 2097152;
const PVV_MAX_REQUESTS = 32;

function pvvRequire(bool $ok, string $message): void
{
    if (!$ok) throw new DomainException($message);
}

function pvvUInt(string $data, int $offset, int $length = 4): int
{
    pvvRequire($offset >= 0 && in_array($length, [2, 4, 8], true)
        && $offset <= strlen($data) - $length, 'Truncated MP4 metadata.');
    $n = 0;
    for ($i = 0; $i < $length; $i++) {
        $byte = ord($data[$offset + $i]);
        pvvRequire($n <= intdiv(PHP_INT_MAX - $byte, 256), 'MP4 number too large.');
        $n = $n * 256 + $byte;
    }
    return $n;
}

// Parse a box header against its parent boundary.
function pvvBox(string $header, int $remaining): array
{
    $size = pvvUInt($header, 0);
    $type = substr($header, 4, 4);
    $head = 8;
    pvvRequire(strlen($type) === 4, 'Invalid MP4 box.');
    if ($size === 1) {
        $size = pvvUInt($header, 8, 8);
        $head = 16;
    } elseif ($size === 0) {
        $size = $remaining;
    }
    pvvRequire($size >= $head && $size <= $remaining, 'Invalid MP4 box size.');
    return ['type' => $type, 'size' => $size, 'head' => $head];
}

function pvvChildren(string $data): array
{
    $result = [];
    $length = strlen($data);
    for ($pos = 0; $pos < $length;) {
        pvvRequire(count($result) < 256, 'Too many MP4 boxes.');
        $box = pvvBox(substr($data, $pos, 16), $length - $pos);
        $box['data'] = substr($data, $pos + $box['head'], $box['size'] - $box['head']);
        $result[] = $box;
        $pos += $box['size'];
    }
    return $result;
}

function pvvOne(array $boxes, string $type): string
{
    $matches = array_values(array_filter($boxes, static function ($box) use ($type) {
        return $box['type'] === $type;
    }));
    pvvRequire(count($matches) === 1, 'Missing or duplicate MP4 box: ' . $type);
    return $matches[0]['data'];
}

function pvvDuration(string $data): array
{
    pvvRequire(strlen($data) >= 20, 'Invalid duration metadata.');
    $version = ord($data[0]);
    pvvRequire($version === 0 || $version === 1, 'Unsupported MP4 header.');
    $scale = pvvUInt($data, $version === 0 ? 12 : 20);
    $ticks = pvvUInt($data, $version === 0 ? 16 : 24, $version === 0 ? 4 : 8);
    pvvRequire($scale > 0 && $ticks > 0 && $ticks / $scale <= 60, 'Video duration exceeds 60 seconds or is invalid.');
    return ['scale' => $scale, 'ticks' => $ticks, 'ms' => (int)ceil($ticks / $scale * 1000)];
}

// Check sample timing and declared sample count, not the compressed frames.
function pvvTiming(array $table, array $duration): void
{
    $stts = pvvOne($table, 'stts');
    $stsz = pvvOne($table, 'stsz');
    $count = pvvUInt($stts, 4);
    pvvRequire($count > 0 && $count <= 100000 && strlen($stts) === 8 + 8 * $count, 'Invalid sample timing.');
    $sampleCount = 0;
    $ticks = 0;
    for ($i = 0; $i < $count; $i++) {
        $n = pvvUInt($stts, 8 + 8 * $i);
        $delta = pvvUInt($stts, 12 + 8 * $i);
        pvvRequire($n > 0 && $delta > 0, 'Invalid sample duration.');
        $sampleCount += $n;
        $ticks += $n * (float)$delta;
        pvvRequire($sampleCount <= 1000000 && $ticks / $duration['scale'] <= 60, 'Sample duration exceeds limits.');
    }
    $fixed = pvvUInt($stsz, 4);
    $declared = pvvUInt($stsz, 8);
    pvvRequire($declared === $sampleCount && strlen($stsz) === ($fixed ? 12 : 12 + 4 * $declared), 'Sample count mismatch.');
    pvvRequire(abs($ticks - $duration['ticks']) <= 1, 'Media timing mismatch.');
}

function pvvParse(callable $read, int $size): array
{
    if (PHP_INT_SIZE < 8) throw new RuntimeException('64-bit PHP required.');
    pvvRequire($size > 0 && $size <= PJMC_VIDEO_MAX_BYTES, 'Invalid video size.');
    $moov = null;
    $ftyp = false;
    $mdat = false;
    $boxes = 0;
    for ($pos = 0; $pos < $size;) {
        pvvRequire(++$boxes <= 24, 'Too many top-level MP4 boxes.');
        $box = pvvBox($read($pos, min(16, $size - $pos)), $size - $pos);
        $length = $box['size'] - $box['head'];
        $start = $pos + $box['head'];
        switch ($box['type']) {
            case 'ftyp':
                pvvRequire(!$ftyp && $length >= 8 && $length <= 1024 && $length % 4 === 0, 'Invalid MP4 file type.');
                $brands = $read($start, $length);
                $supported = ['isom','iso2','iso4','iso5','iso6','mp41','mp42','avc1'];
                $ftyp = in_array(substr($brands, 0, 4), $supported, true);
                for ($i = 8; $i < $length; $i += 4) {
                    $ftyp = $ftyp || in_array(substr($brands, $i, 4), $supported, true);
                }
                pvvRequire($ftyp, 'Unsupported MP4 brand.');
                break;
            case 'moov':
                pvvRequire($moov === null && $length > 0 && $length <= PVV_MAX_METADATA, 'MP4 metadata exceeds limits.');
                $moov = $read($start, $length);
                break;
            case 'mdat':
                $mdat = $mdat || $length > 0;
                break;
            case 'moof':
                throw new DomainException('Fragmented MP4 is not supported.');
        }
        $pos += $box['size'];
    }
    pvvRequire($ftyp && $mdat && $moov !== null, 'Incomplete MP4 container.');
    $movie = pvvChildren($moov);
    $duration = pvvDuration(pvvOne($movie, 'mvhd'));
    $video = null;
    $audio = null;
    foreach ($movie as $box) {
        if ($box['type'] === 'mvex') throw new DomainException('Fragmented MP4 is not supported.');
        if ($box['type'] !== 'trak') continue;
        $track = pvvChildren($box['data']);
        $media = pvvChildren(pvvOne($track, 'mdia'));
        $handler = substr(pvvOne($media, 'hdlr'), 8, 4);
        pvvRequire(in_array($handler, ['vide', 'soun'], true), 'Unsupported media track.');
        $mediaDuration = pvvDuration(pvvOne($media, 'mdhd'));
        $minf = pvvChildren(pvvOne($media, 'minf'));
        $table = pvvChildren(pvvOne($minf, 'stbl'));
        pvvTiming($table, $mediaDuration);
        $stsd = pvvOne($table, 'stsd');
        $entries = pvvChildren(substr($stsd, 8));
        pvvRequire(pvvUInt($stsd, 4) === 1 && count($entries) === 1, 'Unsupported sample descriptions.');
        $entry = $entries[0];
        if ($handler === 'vide') {
            pvvRequire($video === null && in_array($entry['type'], ['avc1','avc3'], true), 'Choose an H.264 MP4 video.');
            pvvRequire(strlen($entry['data']) >= 78, 'Invalid video sample description.');
            $width = pvvUInt($entry['data'], 24, 2);
            $height = pvvUInt($entry['data'], 26, 2);
            pvvRequire($width > 0 && $height > 0 && $width <= 4096 && $height <= 4096, 'Unsupported video resolution.');
            $avcc = pvvOne(pvvChildren(substr($entry['data'], 78)), 'avcC');
            pvvRequire(strlen($avcc) >= 7 && ord($avcc[0]) === 1, 'Invalid H.264 configuration.');
            $video = ['width' => $width, 'height' => $height, 'video_codec_tag' => $entry['type']];
        } else {
            pvvRequire($audio === null && $entry['type'] === 'mp4a', 'Unsupported audio sample description.');
            $audio = 'mp4a';
        }
    }
    pvvRequire($video !== null, 'No supported video track found.');
    return $video + ['duration_ms' => $duration['ms'], 'audio_codec_tag' => $audio, 'verification' => 'metadata_only'];
}

// Read only requested bytes, pinned to the previously confirmed ETag.
function pvvRange(string $url, string $etag, int $size, int $offset, int $length, float $deadline): string
{
    pvvRequire($offset >= 0 && $length > 0 && $length <= PVV_MAX_METADATA && $offset <= $size - $length, 'Invalid media range.');
    $end = $offset + $length - 1;
    $body = '';
    $headers = [];
    $ms = (int)(($deadline - microtime(true)) * 1000);
    if ($ms <= 0) throw new RuntimeException('Video verification timed out.');
    $ch = curl_init($url);
    if ($ch === false) throw new RuntimeException('Storage connection unavailable.');
    try {
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => ['Range: bytes=' . $offset . '-' . $end, 'If-Match: ' . $etag, 'Accept-Encoding: identity'],
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT_MS => min(4000, $ms),
            CURLOPT_TIMEOUT_MS => min(8000, $ms),
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$headers): int {
                if (strpos($line, 'HTTP/') === 0) $headers = [];
                elseif (strpos($line, ':') !== false) {
                    [$name, $value] = explode(':', $line, 2);
                    $headers[strtolower(trim($name))] = trim($value);
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$body, $length): int {
                if (strlen($body) + strlen($chunk) > $length) return 0;
                $body .= $chunk;
                return strlen($chunk);
            }
        ]);
        $ok = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($ok === false || $code !== 206 || strlen($body) !== $length
            || ($headers['content-range'] ?? '') !== "bytes $offset-$end/$size"
            || ($headers['etag'] ?? '') !== $etag) {
            throw new RuntimeException('Video range verification failed.');
        }
        return $body;
    } finally {
        curl_close($ch);
    }
}

// Internal only: caller must supply DB-owned key and expected size.
function pjmcVideoInspect(string $key, int $expectedSize): array
{
    $remote = pjmcVideoVerifyUpload($key, $expectedSize);
    $etag = (string)$remote['etag'];
    if (!preg_match('/\A"[a-fA-F0-9-]{1,128}"\z/', $etag)) {
        throw new RuntimeException('Invalid object ETag.');
    }
    $signed = pjmcVideoReadUrl($key);
    $requests = 0;
    $deadline = microtime(true) + 20;
    $read = static function (int $offset, int $length) use ($signed, $etag, $expectedSize, $deadline, &$requests): string {
        if (++$requests > PVV_MAX_REQUESTS) throw new DomainException('MP4 metadata is too complex.');
        return pvvRange($signed['url'], $etag, $expectedSize, $offset, $length, $deadline);
    };
    return pvvParse($read, $expectedSize) + ['size' => $expectedSize, 'etag' => $etag];
}
