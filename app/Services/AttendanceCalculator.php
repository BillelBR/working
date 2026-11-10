<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Turns the punches of one employee on one day into a result (status, late, early, overtime, worked time).
 * Pure: no database, no clock of its own, so every rule can be tested with plain arrays (tests/calc_test.php).
 *
 * Rules, in the order they are applied:
 *  - punches closer than "dedupe" minutes to the previous kept punch count once;
 *  - the first punch of the day is the arrival, the last is the departure (the in/out flag of the device is not trusted);
 *  - late = minutes between the shift start and the arrival, once the arrival is past the grace period;
 *  - early leave = minutes between the departure and the shift end, once the departure is before the end minus the grace;
 *  - overtime = minutes after the shift end, once they pass the overtime threshold;
 *  - worked = departure - arrival - the shift's fixed break;
 *  - a single punch is "pending" while the day can still get its second one, "incomplete" afterwards;
 *  - no punch on a working day is "absent" only after the day's window is over (before that it is "pending").
 */
final class AttendanceCalculator
{
    public const PRESENT = 'present';
    public const ABSENT = 'absent';
    public const LEAVE = 'leave';
    public const HOLIDAY = 'holiday';
    public const OFF = 'off';
    public const INCOMPLETE = 'incomplete';
    public const PENDING = 'pending';

    /** Start and end (unix time) of the shift that begins on $date. A shift that ends before it starts runs into the next day. */
    public static function bounds(string $date, array $shift): array
    {
        $start = strtotime($date . ' ' . $shift['start_time']);
        $end = strtotime($date . ' ' . $shift['end_time']);
        if ($end <= $start) {
            $end += 86400;
        }
        return [$start, $end];
    }

    /** Punches inside this window belong to $date. Without a shift the window is the calendar day. */
    public static function window(string $date, ?array $shift, int $beforeMin, int $afterMin): array
    {
        if ($shift === null) {
            return [strtotime($date . ' 00:00:00'), strtotime($date . ' 23:59:59')];
        }
        [$s, $e] = self::bounds($date, $shift);
        return [$s - $beforeMin * 60, $e + $afterMin * 60];
    }

    public static function isWorkday(string $date, ?array $shift): bool
    {
        if ($shift === null) {
            return false;
        }
        $days = array_map('intval', array_filter(explode(',', (string) $shift['workdays']), 'strlen'));
        return in_array((int) date('w', strtotime($date)), $days, true);
    }

    /**
     * @param int[] $punches unix times, ascending, already inside the window of the day
     * @param array{now:int, dedupe:int, after:int, holiday:?string, leave:bool, forced_off:bool} $ctx
     * @return array{status:string, first_in:?int, last_out:?int, punch_count:int, scheduled:int, worked:int, late:int, early:int, overtime:int, anomalies:string[]}
     */
    public static function compute(string $date, ?array $shift, array $punches, array $ctx): array
    {
        $kept = [];
        foreach ($punches as $p) {
            if ($kept === [] || $p - end($kept) >= $ctx['dedupe'] * 60) {
                $kept[] = $p;
            }
        }
        $n = count($kept);
        $r = ['status' => self::OFF, 'first_in' => null, 'last_out' => null, 'punch_count' => $n, 'scheduled' => 0,
            'worked' => 0, 'late' => 0, 'early' => 0, 'overtime' => 0, 'anomalies' => []];

        $workday = !$ctx['forced_off'] && self::isWorkday($date, $shift);
        if ($shift !== null && $workday) {
            [$start, $end] = self::bounds($date, $shift);
            $r['scheduled'] = max(0, intdiv($end - $start, 60) - (int) $shift['break_minutes']);
            $dayOver = $ctx['now'] > $end + $ctx['after'] * 60;
        } else {
            $start = $end = null;
            $dayOver = $ctx['now'] > strtotime($date . ' 23:59:59');
        }
        $offDay = $ctx['holiday'] !== null || !$workday;

        if ($n === 0) {
            if ($ctx['holiday'] !== null) {
                $r['status'] = self::HOLIDAY;
            } elseif ($ctx['leave']) {
                $r['status'] = self::LEAVE;
            } elseif (!$workday) {
                $r['status'] = self::OFF;
            } else {
                $r['status'] = $dayOver ? self::ABSENT : self::PENDING;
            }
            return $r;
        }

        $first = $kept[0];
        $last = $kept[$n - 1];
        $r['first_in'] = $first;

        if ($offDay) {
            // somebody came on a holiday or a day off
            $r['anomalies'][] = $ctx['holiday'] !== null ? 'holiday_work' : 'off_day_work';
            if ($n >= 2) {
                $r['last_out'] = $last;
                $r['worked'] = intdiv($last - $first, 60);
                $r['overtime'] = $r['worked'];
            }
            $r['status'] = $n >= 2 || !$dayOver ? self::PRESENT : self::INCOMPLETE;
            if ($n === 1 && $dayOver) {
                $r['anomalies'][] = 'missing_punch';
            }
            return $r;
        }

        if ($ctx['leave']) {
            $r['anomalies'][] = 'punch_on_leave';
        }

        if ($shift !== null) {
            if ($first > $start + (int) $shift['grace_late'] * 60) {
                $r['late'] = intdiv($first - $start, 60);
            }
        }

        if ($n === 1) {
            if ($dayOver) {
                $r['status'] = self::INCOMPLETE;
                $r['anomalies'][] = 'missing_punch';
            } else {
                $r['status'] = self::PENDING;
            }
            return $r;
        }

        $r['last_out'] = $last;
        $r['status'] = self::PRESENT;
        $r['worked'] = max(0, intdiv($last - $first, 60) - ($shift !== null ? (int) $shift['break_minutes'] : 0));
        if ($shift !== null) {
            if ($last < $end - (int) $shift['grace_early'] * 60) {
                $r['early'] = intdiv($end - $last, 60);
            }
            if ((int) $shift['overtime_enabled'] === 1 && $last >= $end + (int) $shift['overtime_min'] * 60) {
                $r['overtime'] = intdiv($last - $end, 60);
            }
        }
        if ($r['worked'] > 16 * 60) {
            $r['anomalies'][] = 'very_long_day';
        }
        if ($n > 2 && $n % 2 === 1) {
            $r['anomalies'][] = 'odd_punches';
        }
        return $r;
    }
}
