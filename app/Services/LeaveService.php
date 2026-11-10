<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Db;
use App\Core\Settings;

/**
 * Leave requests: an employee asks on the portal (status "pending"), HR approves or rejects. Only approved leave changes attendance
 * (the calculator reads status = 'approved'). HR can also record a leave directly: it is approved at once.
 */
final class LeaveService
{
    public const TYPES = ['annual', 'sick', 'unpaid', 'maternity', 'other'];
    public const MAX_DAYS = 120;
    public const MAX_DAYS_BACK = 30;       // an employee may ask for a leave that already started (sick leave): up to 30 days back
    public const MAX_DAYS_AHEAD = 400;

    private static function validDate(string $d): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1 && date('Y-m-d', (int) strtotime($d)) === $d;
    }

    /** Calendar days from..to, both included. */
    public static function days(string $from, string $to): int
    {
        return (int) round((strtotime($to) - strtotime($from)) / 86400) + 1;
    }

    /** How many of the days from..to fall inside a calendar year. */
    public static function daysInYear(string $from, string $to, int $year): int
    {
        $a = max($from, $year . '-01-01');
        $b = min($to, $year . '-12-31');
        return $a > $b ? 0 : self::days($a, $b);
    }

    /** The first pending or approved leave of this employee that touches from..to, or null. */
    public static function overlapping(int $employeeId, string $from, string $to, ?int $exceptId = null): ?array
    {
        return Db::one(
            "SELECT id, type, start_date, end_date, status FROM leaves
              WHERE employee_id = ? AND status IN ('pending', 'approved') AND start_date <= ? AND end_date >= ? AND id <> ? ORDER BY start_date LIMIT 1",
            [$employeeId, $to, $from, $exceptId ?? 0]
        );
    }

    /** @return array{allowance:int, used:int, pending:int, left:int} annual leave of a calendar year, in calendar days */
    public static function balance(int $employeeId, int $year): array
    {
        $allowance = max(0, Settings::int('annual_leave_days', 30));
        $used = 0;
        $pending = 0;
        $rows = Db::all(
            "SELECT start_date, end_date, status FROM leaves WHERE employee_id = ? AND type = 'annual' AND status IN ('approved', 'pending') AND start_date <= ? AND end_date >= ?",
            [$employeeId, $year . '-12-31', $year . '-01-01']
        );
        foreach ($rows as $r) {
            $n = self::daysInYear($r['start_date'], $r['end_date'], $year);
            if ($r['status'] === 'approved') {
                $used += $n;
            } else {
                $pending += $n;
            }
        }
        return ['allowance' => $allowance, 'used' => $used, 'pending' => $pending, 'left' => $allowance - $used];
    }

    /**
     * Checks a period and a type. Returns the key of the error message, or '' when it is acceptable.
     * $fromEmployee applies the portal's limits (not too far back); HR may record older leaves.
     */
    public static function check(int $employeeId, string $type, string $from, string $to, bool $fromEmployee, ?int $exceptId = null): string
    {
        if (!in_array($type, self::TYPES, true) || !self::validDate($from) || !self::validDate($to) || $to < $from) {
            return 'leaves.err';
        }
        if (self::days($from, $to) > self::MAX_DAYS) {
            return 'leaves.err_too_long';
        }
        if ($to > date('Y-m-d', strtotime('+' . self::MAX_DAYS_AHEAD . ' days'))) {
            return 'leaves.err';
        }
        if ($fromEmployee && $from < date('Y-m-d', strtotime('-' . self::MAX_DAYS_BACK . ' days'))) {
            return 'leaves.err_too_old';
        }
        if (self::overlapping($employeeId, $from, $to, $exceptId) !== null) {
            return 'leaves.err_overlap';
        }
        return '';
    }

    /** A request made on the portal. @return array{ok:bool, error:string, id:int} */
    public static function request(int $employeeId, string $type, string $from, string $to, string $reason): array
    {
        if (!Db::val("SELECT 1 FROM employees WHERE id = ? AND status = 'active'", [$employeeId])) {
            return ['ok' => false, 'error' => 'leaves.err', 'id' => 0];
        }
        $to = $to !== '' ? $to : $from;
        $err = self::check($employeeId, $type, $from, $to, true);
        if ($err !== '') {
            return ['ok' => false, 'error' => $err, 'id' => 0];
        }
        $id = Db::insert(
            "INSERT INTO leaves (employee_id, type, start_date, end_date, status, reason, requested_by_employee, created_at) VALUES (?, ?, ?, ?, 'pending', ?, 1, ?)",
            [$employeeId, $type, $from, $to, mb_substr($reason, 0, 255) ?: null, date('Y-m-d H:i:s')]
        );
        Audit::log('leave.request', 'leave', $id, ['employee' => $employeeId, 'type' => $type, 'from' => $from, 'to' => $to]);
        return ['ok' => true, 'error' => '', 'id' => $id];
    }

    /** HR approves or rejects a pending request. @return string '' when done, else the key of the error */
    public static function decide(int $leaveId, bool $approve, string $note): string
    {
        $l = Db::one("SELECT * FROM leaves WHERE id = ? AND status = 'pending'", [$leaveId]);
        if ($l === null) {
            return 'leaves.err_decided';
        }
        $note = mb_substr(trim($note), 0, 255);
        if (!$approve && $note === '') {
            return 'leaves.err_note';
        }
        // HR may have recorded another leave on these days since the request was made
        if ($approve && Db::val("SELECT 1 FROM leaves WHERE employee_id = ? AND status = 'approved' AND start_date <= ? AND end_date >= ? AND id <> ?", [$l['employee_id'], $l['end_date'], $l['start_date'], $leaveId])) {
            return 'leaves.err_overlap';
        }
        Db::exec(
            'UPDATE leaves SET status = ?, decided_by = ?, decided_at = ?, decision_note = ? WHERE id = ?',
            [$approve ? 'approved' : 'rejected', Auth::id(), date('Y-m-d H:i:s'), $note !== '' ? $note : null, $leaveId]
        );
        if ($approve) {
            AttendanceService::recalcRange((int) $l['employee_id'], $l['start_date'], min($l['end_date'], date('Y-m-d')));
        }
        Audit::log($approve ? 'leave.approve' : 'leave.reject', 'leave', $leaveId, ['employee' => $l['employee_id'], 'from' => $l['start_date'], 'to' => $l['end_date'], 'note' => $note]);
        return '';
    }

    /** The employee withdraws a request that nobody has decided yet. */
    public static function cancel(int $leaveId, int $employeeId): bool
    {
        $n = Db::exec("DELETE FROM leaves WHERE id = ? AND employee_id = ? AND status = 'pending'", [$leaveId, $employeeId]);
        if ($n > 0) {
            Audit::log('leave.cancel', 'leave', $leaveId, ['employee' => $employeeId]);
        }
        return $n > 0;
    }

    public static function pendingCount(): int
    {
        static $n = null;
        return $n ??= (int) Db::val("SELECT COUNT(*) FROM leaves WHERE status = 'pending'");
    }
}
