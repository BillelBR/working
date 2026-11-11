<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use App\Core\Settings;

/** Reads punches, shifts, holidays and leaves from the database, asks the calculator, stores one row per employee and day. */
final class AttendanceService
{
    /** @var array<int, ?array> */
    private static array $shifts = [];

    public static function shift(?int $id): ?array
    {
        if ($id === null) {
            return null;
        }
        if (!array_key_exists($id, self::$shifts)) {
            self::$shifts[$id] = Db::one('SELECT * FROM shifts WHERE id = ?', [$id]);
        }
        return self::$shifts[$id];
    }

    public static function forgetShifts(): void
    {
        self::$shifts = [];
    }

    /** Recalculates the days from..to (never beyond today, never before the hire date, never after the end date). Returns the number of days written. */
    public static function recalcRange(int $employeeId, string $from, string $to, bool $force = false): int
    {
        $emp = Db::one('SELECT id, shift_id, hire_date, end_date FROM employees WHERE id = ?', [$employeeId]);
        if ($emp === null) {
            return 0;
        }
        $today = date('Y-m-d');
        if ($to > $today) {
            $to = $today;
        }
        if ($emp['hire_date'] && $from < $emp['hire_date']) {
            $from = $emp['hire_date'];
        }
        $limit = date('Y-m-d', strtotime('-800 days'));                                // no request can make the server rebuild twenty years of days
        if ($from < $limit) {
            $from = $limit;
        }
        if ($emp['end_date'] && $to > $emp['end_date']) {
            $to = $emp['end_date'];
        }
        if ($from > $to) {
            return 0;
        }

        $overrides = [];
        foreach (Db::all('SELECT work_date, shift_id FROM employee_schedule WHERE employee_id = ? AND work_date BETWEEN ? AND ?', [$employeeId, $from, $to]) as $r) {
            $overrides[$r['work_date']] = $r['shift_id'] === null ? null : (int) $r['shift_id'];
        }
        $holidays = [];
        foreach (Db::all('SELECT holiday_date, name FROM holidays WHERE holiday_date BETWEEN ? AND ?', [$from, $to]) as $r) {
            $holidays[$r['holiday_date']] = $r['name'];
        }
        $leaves = Db::all("SELECT start_date, end_date FROM leaves WHERE employee_id = ? AND status = 'approved' AND start_date <= ? AND end_date >= ?", [$employeeId, $to, $from]);
        $leaves = array_merge($leaves, Db::all("SELECT start_date, COALESCE(end_date, '9999-12-31') AS end_date FROM employee_suspensions WHERE employee_id = ? AND start_date <= ? AND COALESCE(end_date, '9999-12-31') >= ?", [$employeeId, $to, $from]));
        $times = [];
        $rangeStart = date('Y-m-d 00:00:00', strtotime($from) - 86400);
        $rangeEnd = date('Y-m-d 23:59:59', strtotime($to) + 2 * 86400);
        foreach (Db::all('SELECT punched_at FROM punches WHERE employee_id = ? AND punched_at BETWEEN ? AND ? ORDER BY punched_at', [$employeeId, $rangeStart, $rangeEnd]) as $r) {
            $times[] = strtotime($r['punched_at']);
        }
        $manual = [];
        if (!$force) {
            foreach (Db::all('SELECT work_date FROM attendance_days WHERE employee_id = ? AND manual = 1 AND work_date BETWEEN ? AND ?', [$employeeId, $from, $to]) as $r) {
                $manual[$r['work_date']] = true;
            }
        }

        $before = Settings::int('window_before', 180);
        $after = Settings::int('window_after', 360);
        $dedupe = Settings::int('dedupe_minutes', 5);
        $now = time();
        $written = 0;

        for ($d = strtotime($from); $d <= strtotime($to); $d = strtotime('+1 day', $d)) {
            $date = date('Y-m-d', $d);
            if (isset($manual[$date])) {
                continue;
            }
            $forcedOff = false;
            if (array_key_exists($date, $overrides)) {
                $shift = self::shift($overrides[$date]);
                $forcedOff = $overrides[$date] === null;
            } else {
                $shift = self::shift($emp['shift_id'] === null ? null : (int) $emp['shift_id']);
            }
            [$ws, $we] = AttendanceCalculator::window($date, $shift, $before, $after);
            $day = array_values(array_filter($times, static fn (int $t): bool => $t >= $ws && $t <= $we));
            $onLeave = false;
            foreach ($leaves as $l) {
                if ($date >= $l['start_date'] && $date <= $l['end_date']) {
                    $onLeave = true;
                    break;
                }
            }
            $res = AttendanceCalculator::compute($date, $shift, $day, [
                'now' => $now, 'dedupe' => $dedupe, 'after' => $after, 'holiday' => $holidays[$date] ?? null,
                'leave' => $onLeave, 'forced_off' => $forcedOff,
            ]);
            self::store($employeeId, $date, $shift, $res, $force);
            $written++;
        }
        return $written;
    }

    private static function store(int $employeeId, string $date, ?array $shift, array $res, bool $force): void
    {
        Db::exec(
            'INSERT INTO attendance_days (employee_id, work_date, shift_id, status, first_in, last_out, punch_count, scheduled_minutes, worked_minutes, late_minutes, early_minutes, overtime_minutes, anomalies, manual, note, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, NULL, ?)
             ON DUPLICATE KEY UPDATE shift_id = VALUES(shift_id), status = VALUES(status), first_in = VALUES(first_in), last_out = VALUES(last_out),
               punch_count = VALUES(punch_count), scheduled_minutes = VALUES(scheduled_minutes), worked_minutes = VALUES(worked_minutes),
               late_minutes = VALUES(late_minutes), early_minutes = VALUES(early_minutes), overtime_minutes = VALUES(overtime_minutes),
               anomalies = VALUES(anomalies), manual = 0, note = ' . ($force ? 'NULL' : 'note') . ', updated_at = VALUES(updated_at)',
            [
                $employeeId, $date, $shift['id'] ?? null, $res['status'],
                $res['first_in'] ? date('Y-m-d H:i:s', $res['first_in']) : null,
                $res['last_out'] ? date('Y-m-d H:i:s', $res['last_out']) : null,
                $res['punch_count'], $res['scheduled'], $res['worked'], $res['late'], $res['early'], $res['overtime'],
                $res['anomalies'] ? implode(',', $res['anomalies']) : null, date('Y-m-d H:i:s'),
            ]
        );
    }

    public static function recalcAll(string $from, string $to, bool $force = false): int
    {
        $n = 0;
        foreach (Db::all('SELECT id FROM employees') as $e) {
            $n += self::recalcRange((int) $e['id'], $from, $to, $force);
        }
        return $n;
    }

    /** Called when a page opens and by the background worker: today and yesterday, at most once a minute. */
    public static function refreshRecent(): void
    {
        $last = Settings::int('last_recalc', 0);
        if (time() - $last < 60) {
            return;
        }
        Settings::set('last_recalc', (string) time());
        self::recalcAll(date('Y-m-d', strtotime('-1 day')), date('Y-m-d'));
    }
}
