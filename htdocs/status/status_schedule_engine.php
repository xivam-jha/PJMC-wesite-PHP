<?php

declare(strict_types=1);

/* PJMC Status — Part 18H.2
 * Internal schedule calculation and lifecycle checks.
 * No database writes, publishing or media deletion.
 */
if (!defined('PJMC_STATUS_SCHEDULE_INTERNAL')
    || PJMC_STATUS_SCHEDULE_INTERNAL !== true) {
    http_response_code(403);
    exit;
}

function pssNow(?DateTimeImmutable $now = null): DateTimeImmutable
{
    $utc = new DateTimeZone('UTC');
    $now = $now ?? new DateTimeImmutable('now', $utc);
    return (new DateTimeImmutable('@' . $now->getTimestamp()))->setTimezone($utc);
}

function pssParseDate(string $value, string $format, string $zone): DateTimeImmutable
{
    $date = DateTimeImmutable::createFromFormat('!' . $format, $value, new DateTimeZone($zone));
    if ($date === false || $date->format($format) !== $value
        || (int)$date->format('Y') < 1000 || (int)$date->format('Y') > 9999) {
        throw new DomainException('Invalid schedule date or time.');
    }
    return $date;
}

function pssUtcString(DateTimeImmutable $date): string
{
    $date = $date->setTimezone(new DateTimeZone('UTC'));
    if ((int)$date->format('Y') < 1000 || (int)$date->format('Y') > 9999) {
        throw new DomainException('Schedule date is outside the supported range.');
    }
    return $date->format('Y-m-d H:i:s');
}

function pssInput(array $input, string $key): string
{
    $value = $input[$key] ?? '';
    if (!is_string($value)) {
        throw new DomainException('Invalid schedule setting.');
    }
    return $value;
}

/* Accept the editor's datetime-local fields in India time.
 * Relative expiry starts at the chosen publication time, not draft creation.
 * Call again at actual publish time for start_mode=now.
 */
function pjmcStatusBuildSchedule(array $input, ?DateTimeImmutable $now = null): array
{
    $now = pssNow($now);
    $startMode = pssInput($input, 'start_mode');
    $expiryMode = pssInput($input, 'expiry_mode');
    $startInput = pssInput($input, 'starts_at_ist');
    $endInput = pssInput($input, 'expires_at_ist');

    if ($startMode === 'now' && $startInput === '') {
        $start = $now;
    } elseif ($startMode === 'schedule') {
        $start = pssParseDate($startInput, 'Y-m-d\TH:i', 'Asia/Kolkata');
        if ($start <= $now) {
            throw new DomainException('Scheduled start must be in the future.');
        }
    } else {
        throw new DomainException('Choose a valid publication time.');
    }

    $hours = ['1h'=>1, '6h'=>6, '12h'=>12, '24h'=>24, '48h'=>48, '7d'=>168];
    $end = null;
    $permanent = 0;
    if ($expiryMode === 'permanent' && $endInput === '') {
        $permanent = 1;
    } elseif ($expiryMode === 'custom') {
        $end = pssParseDate($endInput, 'Y-m-d\TH:i', 'Asia/Kolkata');
    } elseif (isset($hours[$expiryMode]) && $endInput === '') {
        $end = $start->setTimezone(new DateTimeZone('UTC'))
            ->add(new DateInterval('PT' . $hours[$expiryMode] . 'H'));
    } else {
        throw new DomainException('Choose a valid expiry option.');
    }
    if ($end !== null && $end <= $start) {
        throw new DomainException('Expiry must be after the start time.');
    }

    return [
        'starts_at' => pssUtcString($start),
        'expires_at' => $end === null ? null : pssUtcString($end),
        'is_permanent' => $permanent
    ];
}

/* Time/state only. The caller must separately check group, global settings,
 * audience, student permissions and Firebase synchronization.
 * Malformed published schedules fail closed (invalid, never active).
 */
function pjmcStatusScheduleState(array $item, ?DateTimeImmutable $now = null): string
{
    if (!array_key_exists('deleted_at', $item)) return 'invalid';
    if ($item['deleted_at'] !== null) return 'deleted';
    $state = $item['publish_state'] ?? '';
    if ($state === 'draft' || $state === 'hidden') return $state;
    if ($state !== 'published') return 'invalid';

    try {
        $now = pssNow($now);
        $start = pssParseDate(pssInput($item, 'starts_at'), 'Y-m-d H:i:s', 'UTC');
        $permanent = $item['is_permanent'] ?? null;
        if (!in_array($permanent, [0, 1, '0', '1'], true)
            || !array_key_exists('expires_at', $item)) return 'invalid';
        $end = null;
        if ((string)$permanent === '1') {
            if ($item['expires_at'] !== null) return 'invalid';
        } else {
            $end = pssParseDate(pssInput($item, 'expires_at'), 'Y-m-d H:i:s', 'UTC');
            if ($end <= $start) return 'invalid';
        }
        if ($end !== null && $now >= $end) return 'expired';
        return $now < $start ? 'scheduled' : 'active';
    } catch (DomainException $error) {
        return 'invalid';
    }
}
