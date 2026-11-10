<?php
declare(strict_types=1);

// Small pieces of markup used by many views.

function badge(string $kind, string $text): string
{
    return '<span class="badge ' . e($kind) . '">' . e($text) . '</span>';
}

/** Colour of an attendance status. */
function status_kind(string $status): string
{
    return match ($status) {
        'present' => 'ok', 'absent' => 'bad', 'leave', 'holiday' => 'info', 'incomplete' => 'warn', 'pending' => 'primary', default => '',
    };
}

function status_badge(?string $status): string
{
    if ($status === null || $status === '') {
        return '<span class="muted">-</span>';
    }
    return badge(status_kind($status), t('status.' . $status));
}

/** Where a punch came from: the device name, or the way it was entered. */
function punch_source(array $r): string
{
    if (!empty($r['device'])) {
        return (string) $r['device'];
    }
    return t(match ($r['method'] ?? '') {
        'web' => 'punches.source_web',
        'manual' => 'punches.source_manual',
        'import' => 'punches.source_import',
        default => 'punches.source_unknown',
    });
}

function person_name(array $r): string
{
    return trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''));
}

function avatar(array $r): string
{
    $name = person_name($r);
    $init = mb_strtoupper(mb_substr($r['first_name'] ?? '?', 0, 1) . mb_substr($r['last_name'] ?? '', 0, 1));
    $hue = abs(crc32((string) ($r['code'] ?? $name))) % 360;
    return '<span class="avatar" style="background:hsl(' . $hue . ' 48% 42%)">' . e($init) . '</span>';
}

function field_error(array $errors, string $key): string
{
    return isset($errors[$key]) ? '<span class="error">' . e($errors[$key]) . '</span>' : '';
}

/** Anomaly codes stored as "a,b" -> readable badges. */
function anomaly_badges(?string $codes): string
{
    if (!$codes) {
        return '';
    }
    $out = '';
    foreach (explode(',', $codes) as $c) {
        $out .= badge('warn', t('anomaly.' . $c)) . ' ';
    }
    return $out;
}

function hours(int $minutes): string
{
    return number_format($minutes / 60, 1, '.', '');
}
