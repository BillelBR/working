<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Db;
use App\Core\Settings;
use App\Core\View;
use App\Services\PayrollService;

final class PayrollController
{
    private static function period(string $v): string
    {
        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $v) ? $v : date('Y-m');
    }

    private static function amount(string $key): float
    {
        $v = str_replace([' ', ','], ['', '.'], post($key, '0'));
        return is_numeric($v) ? round(max(0, min(99999999, (float) $v)), 2) : 0.0;
    }

    public static function index(): void
    {
        PayrollService::generateDue();
        $period = self::period(qs('period'));
        $status = qs('status');
        $sql = 'SELECT p.*, e.code, e.first_name, e.last_name, d.name AS dept
                  FROM payments p JOIN employees e ON e.id = p.employee_id LEFT JOIN departments d ON d.id = e.department_id
                 WHERE p.period = ?';
        $args = [$period];
        if ($status === 'due' || $status === 'paid') {
            $sql .= ' AND p.status = ?';
            $args[] = $status;
        }
        $rows = Db::all($sql . ' ORDER BY p.status ASC, e.first_name, e.last_name', $args);
        $totals = Db::one("SELECT COALESCE(SUM(net_amount), 0) AS total, COALESCE(SUM(CASE WHEN status = 'paid' THEN net_amount END), 0) AS paid, COALESCE(SUM(CASE WHEN status = 'due' THEN net_amount END), 0) AS due, COUNT(*) AS n,
                                  COALESCE(SUM(status = 'paid'), 0) AS n_paid FROM payments WHERE period = ?", [$period]);
        $upcoming = [];
        if (PayrollService::dueDate($period) > date('Y-m-d')) {
            $upcoming = Db::all(
                "SELECT e.id, e.code, e.first_name, e.last_name, e.base_salary FROM employees e
                  WHERE e.status = 'active' AND e.base_salary > 0 AND (e.hire_date IS NULL OR e.hire_date <= ?)
                    AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.employee_id = e.id AND p.period = ?) ORDER BY e.first_name",
                [date('Y-m-t', strtotime($period . '-01')), $period]
            );
        }
        $overdue = (int) Db::val("SELECT COUNT(*) FROM payments WHERE status = 'due' AND due_date < ?", [date('Y-m-d')]);
        $hints = [];
        foreach ($rows as $r) {
            if ($r['status'] === 'due') {
                $hints[(int) $r['id']] = PayrollService::attendanceHint((int) $r['employee_id'], $period);
            }
        }
        View::render('payroll/index', [
            'title' => t('nav.payroll'), 'active' => 'payroll', 'period' => $period, 'status' => $status, 'rows' => $rows, 'totals' => $totals,
            'upcoming' => $upcoming, 'dueDate' => PayrollService::dueDate($period), 'overdue' => $overdue, 'hints' => $hints,
            'prev' => date('Y-m', strtotime($period . '-01 -1 month')), 'next' => date('Y-m', strtotime($period . '-01 +1 month')),
        ]);
    }

    public static function update(): void
    {
        $id = (int) post('id');
        $ok = PayrollService::update($id, self::amount('base_amount'), self::amount('additions'), self::amount('deductions'), post('note'));
        flash($ok ? 'ok' : 'err', t($ok ? 'payroll.updated' : 'payroll.err_locked'));
        redirect('payroll?period=' . self::period(post('period')));
    }

    public static function pay(): void
    {
        $id = (int) post('id');
        $paidDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', post('paid_date')) && post('paid_date') <= date('Y-m-d') ? post('paid_date') : date('Y-m-d');
        $paidAt = $paidDate . ' ' . ($paidDate === date('Y-m-d') ? date('H:i:s') : '12:00:00');
        $no = PayrollService::markPaid($id, self::amount('base_amount'), self::amount('additions'), self::amount('deductions'), post('method'), $paidAt, post('note'));
        if ($no === null) {
            flash('err', t('payroll.err_locked'));
            redirect('payroll?period=' . self::period(post('period')));
        }
        flash('ok', t('payroll.paid_ok', ['no' => $no]));
        redirect(post('print') === '1' ? 'payroll/statement?id=' . $id : 'payroll?period=' . self::period(post('period')));
    }

    public static function reopen(): void
    {
        $ok = PayrollService::reopen((int) post('id'));
        flash($ok ? 'ok' : 'err', t($ok ? 'payroll.reopened' : 'payroll.err_locked'));
        redirect('payroll?period=' . self::period(post('period')));
    }

    /** Printable statement of one paid row (?id=) or of every paid row of a month (?period=). */
    public static function statement(): void
    {
        $id = (int) qs('id');
        $sql = "SELECT p.*, e.code, e.first_name, e.last_name, e.position, e.national_id, e.hire_date, d.name AS dept, u.full_name AS paid_by_name
                  FROM payments p JOIN employees e ON e.id = p.employee_id LEFT JOIN departments d ON d.id = e.department_id LEFT JOIN users u ON u.id = p.paid_by
                 WHERE p.status = 'paid' AND ";
        if ($id > 0) {
            $rows = Db::all($sql . 'p.id = ?', [$id]);
        } else {
            $rows = Db::all($sql . 'p.period = ? ORDER BY e.first_name, e.last_name', [self::period(qs('period'))]);
        }
        if ($rows === []) {
            flash('err', t('payroll.err_nostatement'));
            redirect('payroll');
        }
        $hints = [];
        foreach ($rows as $r) {
            $hints[(int) $r['id']] = PayrollService::attendanceHint((int) $r['employee_id'], $r['period']);
        }
        View::render('payroll/statement', ['title' => t('payroll.statement'), 'rows' => $rows, 'hints' => $hints, 'company' => Settings::get('company_name'), 'printPage' => true], 'layout_plain');
    }
}
