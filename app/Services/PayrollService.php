<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Db;
use App\Core\Settings;

/**
 * Salary payment TRACKING (not a payroll engine): one row per employee and month appears when the pay day arrives,
 * the person in charge marks it paid, and a printable statement is available. Amounts are entered by hand.
 */
final class PayrollService
{
    public const METHODS = ['cash', 'bank', 'ccp', 'other'];

    public static function dueDate(string $period): string
    {
        $days = (int) date('t', strtotime($period . '-01'));
        $day = Settings::int('pay_day', 28);
        $day = ($day <= 0 || $day > $days) ? $days : $day;
        return sprintf('%s-%02d', $period, $day);
    }

    /** Creates the rows that are due and do not exist yet. Returns how many were created. */
    public static function generateDue(): int
    {
        $current = date('Y-m');
        $start = Settings::get('payroll_start') ?: '';
        if ($start === '') {
            $start = $current;
            Settings::set('payroll_start', $start);
        }
        $today = date('Y-m-d');
        $created = 0;
        $employees = Db::all("SELECT id, base_salary, hire_date, end_date, status FROM employees WHERE base_salary > 0 AND (status = 'active' OR end_date IS NOT NULL)");
        foreach ($employees as $e) {
            $from = $start;
            if ($e['hire_date'] && substr($e['hire_date'], 0, 7) > $from) {
                $from = substr($e['hire_date'], 0, 7);
            }
            $last = $current;
            if ($e['end_date'] && substr($e['end_date'], 0, 7) < $last) {
                $last = substr($e['end_date'], 0, 7);
            }
            $guard = 0;
            for ($p = $from; $p <= $last && $guard < 120; $p = date('Y-m', strtotime($p . '-01 +1 month')), $guard++) {
                $due = self::dueDate($p);
                if ($due > $today) {
                    break;
                }
                $st = Db::q(
                    'INSERT IGNORE INTO payments (employee_id, period, due_date, base_amount, additions, deductions, net_amount, status, created_at) VALUES (?, ?, ?, ?, 0, 0, ?, \'due\', ?)',
                    [$e['id'], $p, $due, $e['base_salary'], $e['base_salary'], date('Y-m-d H:i:s')]
                );
                $created += $st->rowCount();
            }
        }
        return $created;
    }

    public static function net(float $base, float $additions, float $deductions): float
    {
        return round($base + $additions - $deductions, 2);
    }

    /** Edits the amounts of a row that is not paid yet. */
    public static function update(int $id, float $base, float $additions, float $deductions, string $note): bool
    {
        $n = Db::exec(
            "UPDATE payments SET base_amount = ?, additions = ?, deductions = ?, net_amount = ?, note = ? WHERE id = ? AND status = 'due'",
            [$base, $additions, $deductions, self::net($base, $additions, $deductions), $note !== '' ? mb_substr($note, 0, 255) : null, $id]
        );
        return $n > 0;
    }

    public static function markPaid(int $id, float $base, float $additions, float $deductions, string $method, string $paidAt, string $note): ?string
    {
        $row = Db::one("SELECT id, employee_id, period FROM payments WHERE id = ? AND status = 'due'", [$id]);
        if ($row === null) {
            return null;
        }
        $method = in_array($method, self::METHODS, true) ? $method : 'cash';
        $net = self::net($base, $additions, $deductions);
        $no = Db::transaction(static function () use ($id, $base, $additions, $deductions, $net, $method, $paidAt, $note): string {
            Db::val("SELECT v FROM settings WHERE k = 'statement_seq' FOR UPDATE");
            $seq = Settings::int('statement_seq', 0) + 1;
            Settings::set('statement_seq', (string) $seq);
            $no = sprintf('BP-%s-%04d', date('Y', strtotime($paidAt)), $seq);
            Db::exec(
                "UPDATE payments SET base_amount = ?, additions = ?, deductions = ?, net_amount = ?, status = 'paid', paid_at = ?, paid_by = ?, method = ?, statement_no = ?, note = ? WHERE id = ?",
                [$base, $additions, $deductions, $net, $paidAt, Auth::id(), $method, $no, $note !== '' ? mb_substr($note, 0, 255) : null, $id]
            );
            return $no;
        });
        Audit::log('payment.paid', 'payment', $id, ['employee' => $row['employee_id'], 'period' => $row['period'], 'net' => $net, 'method' => $method, 'statement' => $no]);
        return $no;
    }

    /** An administrator can reopen a paid row to correct it; the statement number is kept out of use and a new one is given on the next payment. */
    public static function reopen(int $id): bool
    {
        $row = Db::one("SELECT employee_id, period, statement_no, net_amount FROM payments WHERE id = ? AND status = 'paid'", [$id]);
        if ($row === null) {
            return false;
        }
        Db::exec("UPDATE payments SET status = 'due', paid_at = NULL, paid_by = NULL, method = NULL, statement_no = NULL WHERE id = ?", [$id]);
        Audit::log('payment.reopened', 'payment', $id, ['employee' => $row['employee_id'], 'period' => $row['period'], 'was_statement' => $row['statement_no'], 'was_net' => $row['net_amount']]);
        return true;
    }

    /** Facts that help the person deciding deductions: absences and lateness of the month (information only). */
    public static function attendanceHint(int $employeeId, string $period): array
    {
        $first = $period . '-01';
        $last = date('Y-m-t', strtotime($first));
        $r = Db::one(
            "SELECT COALESCE(SUM(status = 'absent'), 0) AS absent, COALESCE(SUM(late_minutes), 0) AS late, COALESCE(SUM(overtime_minutes), 0) AS overtime, COALESCE(SUM(status = 'present'), 0) AS present
               FROM attendance_days WHERE employee_id = ? AND work_date BETWEEN ? AND ?",
            [$employeeId, $first, $last]
        );
        return ['absent' => (int) ($r['absent'] ?? 0), 'late' => (int) ($r['late'] ?? 0), 'overtime' => (int) ($r['overtime'] ?? 0), 'present' => (int) ($r['present'] ?? 0)];
    }
}
