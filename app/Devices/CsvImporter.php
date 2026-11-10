<?php
declare(strict_types=1);

namespace App\Devices;

/**
 * Reads punches from a file exported by ANY device or software: USB export of a terminal (attlog.dat, tab separated),
 * CSV / TXT with or without a header line. The delimiter, the columns and the date format are detected.
 * This is the fallback that works with every brand.
 */
final class CsvImporter
{
    private const ID_NAMES = ['id', 'pin', 'userid', 'user id', 'user_id', 'badge', 'badgenumber', 'badge number', 'emp', 'empid', 'emp id', 'employee', 'employee id', 'employeeid', 'code', 'matricule', 'no', 'no.', 'ac-no', 'ac no', 'enrollno', 'enroll number'];
    private const DATETIME_NAMES = ['datetime', 'date time', 'date/time', 'date_time', 'date/heure', 'date heure', 'date et heure', 'timestamp', 'horodatage', 'punch', 'punch time', 'checktime', 'check time', 'attendance time', 'time'];
    private const DATE_NAMES = ['date', 'jour', 'day'];
    private const TIME_NAMES = ['time', 'hour', 'clock', 'heure'];   // "time" next to a "date" column is the time of day
    private const STATE_NAMES = ['state', 'status', 'type', 'direction', 'in/out', 'inout', 'check type', 'checktype', 'punch state'];

    /** @return array{rows: array<int, array{code:string, ts:int, direction:string}>, skipped:int, delimiter:string, header:bool, error:string} */
    public static function parse(string $content): array
    {
        $out = ['rows' => [], 'skipped' => 0, 'delimiter' => '', 'header' => false, 'error' => ''];
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        if (str_starts_with($content, "\xFF\xFE") || str_starts_with($content, "\xFE\xFF")) {
            $content = mb_convert_encoding($content, 'UTF-8', 'UTF-16');
        }
        $lines = array_values(array_filter(array_map('rtrim', preg_split('/\r\n|\r|\n/', $content) ?: []), static fn (string $l): bool => trim($l) !== ''));
        if ($lines === []) {
            $out['error'] = 'import.err_empty';
            return $out;
        }
        $delim = self::delimiter(array_slice($lines, 0, 20));
        $out['delimiter'] = $delim === "\t" ? 'tab' : $delim;
        $rows = array_map(static fn (string $l): array => array_map('trim', $delim === ' ' ? (preg_split('/\s+/', trim($l)) ?: []) : str_getcsv($l, $delim, '"', '')), $lines);

        $map = self::headerMap($rows[0]);
        if ($map !== null) {
            $out['header'] = true;
            array_shift($rows);
        } else {
            $map = self::guessMap($rows[0]);
        }
        if ($map === null) {
            $out['error'] = 'import.err_columns';
            return $out;
        }

        foreach ($rows as $r) {
            $code = trim((string) ($r[$map['id']] ?? ''));
            if ($map['datetime'] !== null) {
                $ts = self::parseDate((string) ($r[$map['datetime']] ?? ''));
            } else {
                $ts = self::parseDate(trim((string) ($r[$map['date']] ?? '')) . ' ' . trim((string) ($r[$map['time']] ?? '')));
            }
            if ($code === '' || $ts === null) {
                $out['skipped']++;
                continue;
            }
            $dir = 'unknown';
            if ($map['state'] !== null) {
                $s = strtolower(trim((string) ($r[$map['state']] ?? '')));
                $dir = in_array($s, ['0', 'in', 'c/in', 'check-in', 'checkin', 'entree', 'entrée', 'دخول'], true) ? 'in'
                    : (in_array($s, ['1', 'out', 'c/out', 'check-out', 'checkout', 'sortie', 'خروج'], true) ? 'out' : 'unknown');
            }
            $out['rows'][] = ['code' => $code, 'ts' => $ts, 'direction' => $dir, 'method' => 'import'];
        }
        if ($out['rows'] === []) {
            $out['error'] = 'import.err_nothing';
        }
        return $out;
    }

    /** The first of tab, semicolon, comma, pipe that splits every sample line into the same number (2 or more) of columns; the space only as a last resort. */
    private static function delimiter(array $sample): string
    {
        $fallback = null;
        $fallbackCols = 1;
        foreach (["\t", ';', ',', '|', ' '] as $d) {
            $counts = array_map(static fn (string $l): int => count($d === ' ' ? (preg_split('/\s+/', trim($l)) ?: []) : str_getcsv($l, $d, '"', '')), $sample);
            $min = min($counts);
            if ($min >= 2 && count(array_unique($counts)) === 1) {
                return $d;
            }
            if ($min > $fallbackCols) {
                $fallbackCols = $min;
                $fallback = $d;
            }
        }
        return $fallback ?? "\t";
    }

    private static function norm(string $s): string
    {
        return strtolower(trim(preg_replace('/[^\p{L}\p{N}\/. _-]/u', '', $s) ?? ''));
    }

    private static function headerMap(array $first): ?array
    {
        $map = ['id' => null, 'datetime' => null, 'date' => null, 'time' => null, 'state' => null];
        foreach ($first as $i => $h) {
            $n = self::norm((string) $h);
            if ($map['id'] === null && in_array($n, self::ID_NAMES, true)) {
                $map['id'] = $i;
            } elseif ($map['datetime'] === null && in_array($n, self::DATETIME_NAMES, true)) {
                $map['datetime'] = $i;
            } elseif ($map['date'] === null && in_array($n, self::DATE_NAMES, true)) {
                $map['date'] = $i;
            } elseif ($map['time'] === null && in_array($n, self::TIME_NAMES, true)) {
                $map['time'] = $i;
            } elseif ($map['state'] === null && in_array($n, self::STATE_NAMES, true)) {
                $map['state'] = $i;
            }
        }
        if ($map['id'] === null) {
            return null;
        }
        // "Date" and "Time" columns side by side: "Time" is the time of day, not a full date and time
        if ($map['date'] !== null && $map['datetime'] !== null && in_array(self::norm((string) $first[$map['datetime']]), self::TIME_NAMES, true)) {
            $map['time'] = $map['datetime'];
            $map['datetime'] = null;
        }
        if ($map['datetime'] === null && ($map['date'] === null || $map['time'] === null)) {
            return null;
        }
        return $map;
    }

    /** No header: the first column is the id, the first column that looks like a date and time is the moment, a small number after it is the state. */
    private static function guessMap(array $first): ?array
    {
        foreach ($first as $i => $v) {
            if ($i > 0 && self::parseDate((string) $v) !== null && preg_match('/\d[:.]\d/', (string) $v)) {
                $state = null;
                $next = $first[$i + 1] ?? null;
                if ($next !== null && ctype_digit((string) $next) && strlen((string) $next) <= 2) {
                    $state = $i + 1;
                }
                return ['id' => 0, 'datetime' => $i, 'date' => null, 'time' => null, 'state' => $state];
            }
        }
        return null;
    }

    public static function parseDate(string $v): ?int
    {
        $v = trim($v);
        if ($v === '') {
            return null;
        }
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y/m/d H:i:s', 'Y/m/d H:i', 'd/m/Y H:i:s', 'd/m/Y H:i', 'd-m-Y H:i:s', 'd-m-Y H:i', 'd.m.Y H:i:s', 'd.m.Y H:i', 'Y-m-d\TH:i:s', 'd/m/Y G:i:s', 'd/m/Y G:i'] as $fmt) {
            $d = \DateTime::createFromFormat('!' . $fmt, $v);
            $err = \DateTime::getLastErrors();
            if ($d !== false && (!$err || ($err['warning_count'] === 0 && $err['error_count'] === 0))) {
                return $d->getTimestamp();
            }
        }
        return null;
    }
}
