<?php

// PJMC Smart Countdown — shared server-side data contract.
// Include from admin notification handlers; no database or network I/O.

function pjmcTimerTimestamp($value): int
{
    if (is_string($value) && preg_match('/\A[0-9]{1,10}\z/', $value)) {
        $value = (int) $value;
    }
    if (!is_int($value) || $value <= 0 || $value > 4102444800) {
        throw new InvalidArgumentException('Invalid timer timestamp.');
    }
    return $value;
}

function pjmcTimerIstTimestamp(string $date, string $time): int
{
    $input = trim($date) . ' ' . trim($time);
    $parsed = DateTimeImmutable::createFromFormat(
        '!Y-m-d H:i', $input, new DateTimeZone('Asia/Kolkata')
    );
    if ($parsed === false || $parsed->format('Y-m-d H:i') !== $input) {
        throw new InvalidArgumentException('Select a valid date and time (IST).');
    }
    return pjmcTimerTimestamp($parsed->getTimestamp());
}

function pjmcTimerColor($value, string $default): string
{
    if ($value === null || $value === '') {
        $value = $default;
    }
    if (!is_string($value) || !preg_match('/\A#[0-9A-Fa-f]{6}\z/', $value)) {
        throw new InvalidArgumentException('Use a valid HEX color (#RRGGBB).');
    }
    return strtoupper($value);
}

function pjmcTimerText($value, int $max, bool $required = false): string
{
    if (!is_string($value)) {
        throw new InvalidArgumentException('Invalid timer text.');
    }
    $value = trim($value);
    $length = preg_match_all('/./us', $value, $matches);
    if ($length === false || $length > $max || ($required && $value === '')) {
        throw new InvalidArgumentException('Timer text is missing or too long.');
    }
    return $value;
}

function pjmcTimerUrl($value): string
{
    if (!is_string($value)) {
        throw new InvalidArgumentException('Invalid timer button link.');
    }
    $url = trim($value);
    if (strlen($url) > 1024 || preg_match('/[\x00-\x20\x7F\\\\]/', $url)
        || filter_var($url, FILTER_VALIDATE_URL) === false) {
        throw new InvalidArgumentException('Enter a valid HTTPS button link.');
    }
    $parts = parse_url($url);
    if ($parts === false || strtolower($parts['scheme'] ?? '') !== 'https'
        || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
        throw new InvalidArgumentException('Only HTTPS button links are allowed.');
    }
    return $url;
}

function pjmcTimerBool($value): bool
{
    if ($value === true || $value === 1 || $value === '1') {
        return true;
    }
    if ($value === false || $value === 0 || $value === '0' || $value === null) {
        return false;
    }
    throw new InvalidArgumentException('Invalid timer option.');
}

/** Canonical timer. A null value means no timer. All timestamps use Unix seconds. */
function pjmcTimerNormalize(?array $raw): ?array
{
    if ($raw === null || !pjmcTimerBool($raw['enabled'] ?? false)) {
        return null;
    }
    if (($raw['version'] ?? 1) !== 1 || !is_array($raw['completion'] ?? null)) {
        throw new InvalidArgumentException('Invalid timer configuration.');
    }
    $completion = $raw['completion'];
    return [
        'version' => 1,
        'enabled' => true,
        'end_at' => pjmcTimerTimestamp($raw['end_at'] ?? null),
        'text_color' => pjmcTimerColor($raw['text_color'] ?? null, '#FFFFFF'),
        'background_color' => pjmcTimerColor($raw['background_color'] ?? null, '#DC2626'),
        'completion' => [
            'title' => pjmcTimerText($completion['title'] ?? '', 160),
            'message' => pjmcTimerText($completion['message'] ?? '', 1000),
            'text' => pjmcTimerText($completion['text'] ?? '', 60, true),
            'url' => pjmcTimerUrl($completion['url'] ?? null),
            'text_color' => pjmcTimerColor($completion['text_color'] ?? null, '#FFFFFF'),
            'background_color' => pjmcTimerColor($completion['background_color'] ?? null, '#15803D'),
            'sound' => pjmcTimerBool($completion['sound'] ?? false),
        ],
    ];
}

/** Validate against the actual notification lifetime, not a fresh five-day window. */
function pjmcTimerValidateWindow(array $timer, int $createdAt, int $expiresAt, bool $allowElapsed = false): void
{
    $createdAt = pjmcTimerTimestamp($createdAt);
    $expiresAt = pjmcTimerTimestamp($expiresAt);
    $endAt = pjmcTimerTimestamp($timer['end_at'] ?? null);
    $effectiveExpiry = min($expiresAt, $createdAt + 5 * 24 * 60 * 60);
    if ($endAt <= $createdAt || $endAt >= $effectiveExpiry) {
        throw new InvalidArgumentException('Timer must end before notification expiry.');
    }
    if (!$allowElapsed && $endAt <= time()) {
        throw new InvalidArgumentException('Timer must end in the future.');
    }
}

/** Extract timer from the existing link JSON. Legacy links have no timer. */
function pjmcTimerFromLink(string $link): ?array
{
    $decoded = json_decode($link, true);
    if (!is_array($decoded) || !array_key_exists('timer', $decoded) || $decoded['timer'] === null) {
        return null;
    }
    if (!is_array($decoded['timer'])) {
        throw new InvalidArgumentException('Invalid saved timer.');
    }
    return pjmcTimerNormalize($decoded['timer']);
}

/** Merge timer without dropping existing actions or the normal main button. */
function pjmcTimerAttach(array $linkData, ?array $timer): array
{
    $timer = pjmcTimerNormalize($timer);
    if ($timer === null) {
        unset($linkData['timer']);
    } else {
        $linkData['timer'] = $timer;
    }
    return $linkData;
}

/** Firestore REST value; explicit null clears a previously configured timer. */
function pjmcTimerFirestoreValue(?array $timer): array
{
    $timer = pjmcTimerNormalize($timer);
    if ($timer === null) {
        return ['nullValue' => null];
    }
    $completion = $timer['completion'];
    $fields = [];
    foreach (['title', 'message', 'text', 'url', 'text_color', 'background_color'] as $key) {
        $fields[$key] = ['stringValue' => $completion[$key]];
    }
    $fields['sound'] = ['booleanValue' => $completion['sound']];
    return ['mapValue' => ['fields' => [
        'version' => ['integerValue' => '1'],
        'enabled' => ['booleanValue' => true],
        'end_at' => ['integerValue' => (string) $timer['end_at']],
        'text_color' => ['stringValue' => $timer['text_color']],
        'background_color' => ['stringValue' => $timer['background_color']],
        'completion' => ['mapValue' => ['fields' => $fields]],
    ]]];
}