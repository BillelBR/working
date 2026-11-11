<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Db;
use App\Core\EmployeeAuth;
use App\Core\Settings;
use App\Core\View;
use App\Services\AttendanceService;
use App\Services\LeaveService;
use App\Services\PayrollService;

/**
 * The employee portal (/me): an employee signs in with the number and PIN of the web clock and sees only his own things:
 * today, attendance of a month, leave balance and requests, paid salary statements, change of PIN.
 * Every query below is filtered by the employee of the session: there is no id in the address that could point at somebody else.
 */
final class PortalController
{
    /** The portal can be switched off, or limited to some networks (Settings). */
    private static function gate(): void
    {
        $key = null;
        if (!Settings::bool('portal_enabled')) {
            $key = 'portal.err_disabled';
        } elseif (!net_allows((string) Settings::get('portal_allowed_nets'), client_ip())) {
            $key = 'portal.err_network';
        }
        if ($key !== null) {
            http_response_code(403);
            View::render('error', ['code' => 403, 'message' => t($key), 'title' => '403'], 'layout_plain');
            exit;
        }
    }

    private static function page(string $view, string $active, array $data = []): void
    {
        View::render($view, $data + ['title' => t('portal.' . $active), 'active' => $active, 'me' => EmployeeAuth::employee()], 'layout_portal');
    }

    private static function me(): int
    {
        return (int) EmployeeAuth::id();
    }

    public static function loginForm(): void
    {
        self::gate();
        if (EmployeeAuth::check()) {
            redirect('me');
        }
        $c = qs('c');
        View::render('portal/login', ['title' => t('portal.login_title'), 'error' => '', 'company' => Settings::get('company_name'), 'prefill' => preg_match('/^[A-Za-z0-9_.-]{1,30}$/', $c) ? $c : ''], 'layout_plain');
    }

    public static function login(): void
    {
        self::gate();
        $res = EmployeeAuth::attempt(post('code'), (string) ($_POST['pin'] ?? ''), client_ip());
        if (!$res['ok']) {
            http_response_code($res['error'] === 'portal.err_locked' ? 429 : 401);
            View::render('portal/login', ['title' => t('portal.login_title'), 'error' => t($res['error']), 'company' => Settings::get('company_name'), 'prefill' => preg_match('/^[A-Za-z0-9_.-]{1,30}$/', post('code')) ? post('code') : ''], 'layout_plain');
            return;
        }
        Audit::log('portal.login', 'employee', EmployeeAuth::id());
        if (EmployeeAuth::mustChangePin()) {
            flash('ok', t('portal.must_change'));
            redirect('me/pin');
        }
        redirect('me');
    }

    public static function logout(): void
    {
        EmployeeAuth::logout();
        redirect('me/login');
    }

    public static function home(): void
    {
        self::gate();
        $id = self::me();
        AttendanceService::refreshRecent();
        $today = date('Y-m-d');
        $day = Db::one(
            'SELECT a.*, s.name AS shift_name, s.start_time, s.end_time FROM attendance_days a LEFT JOIN shifts s ON s.id = a.shift_id WHERE a.employee_id = ? AND a.work_date = ?',
            [$id, $today]
        );
        $month = Db::one(
            "SELECT COALESCE(SUM(status = 'present'), 0) AS present, COALESCE(SUM(status = 'absent'), 0) AS absent, COALESCE(SUM(late_minutes > 0), 0) AS late_days,
                    COALESCE(SUM(late_minutes), 0) AS late_min, COALESCE(SUM(overtime_minutes), 0) AS overtime, COALESCE(SUM(worked_minutes), 0) AS worked
               FROM attendance_days WHERE employee_id = ? AND work_date >= ?",
            [$id, date('Y-m-01')]
        );
        self::page('portal/home', 'home', [
            'day' => $day, 'month' => $month,
            'punches' => Db::all('SELECT punched_at, method FROM punches WHERE employee_id = ? AND punched_at >= ? ORDER BY punched_at', [$id, $today . ' 00:00:00']),
            'balance' => LeaveService::balance($id, (int) date('Y')),
            'pending' => (int) Db::val("SELECT COUNT(*) FROM leaves WHERE employee_id = ? AND status = 'pending'", [$id]),
            'nextLeave' => Db::one("SELECT type, start_date, end_date FROM leaves WHERE employee_id = ? AND status = 'approved' AND end_date >= ? ORDER BY start_date LIMIT 1", [$id, $today]),
            'lastPaid' => Db::one("SELECT id, period, net_amount, paid_at FROM payments WHERE employee_id = ? AND status = 'paid' ORDER BY period DESC LIMIT 1", [$id]),
        ]);
    }

    public static function attendance(): void
    {
        self::gate();
        $id = self::me();
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', qs('month')) ? qs('month') : date('Y-m');
        if ($month > date('Y-m')) {
            $month = date('Y-m');
        }
        $first = $month . '-01';
        $last = min(date('Y-m-t', strtotime($first)), date('Y-m-d'));
        if ($month === date('Y-m')) {
            AttendanceService::refreshRecent();
        } elseif ((int) Db::val('SELECT COUNT(*) FROM attendance_days WHERE employee_id = ? AND work_date BETWEEN ? AND ?', [$id, $first, $last]) === 0) {
            AttendanceService::recalcRange($id, $first, $last);
        }
        $days = Db::all(
            'SELECT a.*, s.name AS shift_name FROM attendance_days a LEFT JOIN shifts s ON s.id = a.shift_id WHERE a.employee_id = ? AND a.work_date BETWEEN ? AND ? ORDER BY a.work_date DESC',
            [$id, $first, $last]
        );
        $sum = ['present' => 0, 'absent' => 0, 'leave' => 0, 'late_days' => 0, 'late_min' => 0, 'overtime' => 0, 'worked' => 0];
        foreach ($days as $d) {
            $sum['present'] += $d['status'] === 'present' ? 1 : 0;
            $sum['absent'] += $d['status'] === 'absent' ? 1 : 0;
            $sum['leave'] += $d['status'] === 'leave' ? 1 : 0;
            $sum['late_days'] += (int) $d['late_minutes'] > 0 ? 1 : 0;
            $sum['late_min'] += (int) $d['late_minutes'];
            $sum['overtime'] += (int) $d['overtime_minutes'];
            $sum['worked'] += (int) $d['worked_minutes'];
        }
        self::page('portal/attendance', 'attendance', [
            'month' => $month, 'days' => $days, 'sum' => $sum,
            'prev' => date('Y-m', strtotime($first . ' -1 month')), 'next' => $month < date('Y-m') ? date('Y-m', strtotime($first . ' +1 month')) : null,
        ]);
    }

    public static function leaves(): void
    {
        self::gate();
        $id = self::me();
        $year = (int) date('Y');
        self::page('portal/leaves', 'leaves', [
            'rows' => Db::all('SELECT * FROM leaves WHERE employee_id = ? ORDER BY start_date DESC, id DESC LIMIT 100', [$id]),
            'balance' => LeaveService::balance($id, $year), 'year' => $year,
            'types' => LeaveService::TYPES, 'old' => $_SESSION['leave_old'] ?? [],
        ]);
        unset($_SESSION['leave_old']);
    }

    public static function requestLeave(): void
    {
        self::gate();
        $res = LeaveService::request(self::me(), post('type'), post('start_date'), post('end_date'), post('reason'));
        if ($res['ok']) {
            flash('ok', t('portal.request_sent'));
        } else {
            flash('err', t($res['error']));
            $_SESSION['leave_old'] = ['type' => post('type'), 'start_date' => post('start_date'), 'end_date' => post('end_date'), 'reason' => post('reason')];
        }
        redirect('me/leaves');
    }

    public static function cancelLeave(): void
    {
        self::gate();
        $ok = LeaveService::cancel((int) post('id'), self::me());
        flash($ok ? 'ok' : 'err', t($ok ? 'portal.cancel_done' : 'leaves.err_decided'));
        redirect('me/leaves');
    }

    public static function payments(): void
    {
        self::gate();
        self::page('portal/payments', 'payments', [
            'rows' => Db::all("SELECT id, period, due_date, base_amount, additions, deductions, net_amount, status, paid_at, method, statement_no FROM payments WHERE employee_id = ? ORDER BY period DESC LIMIT 36", [self::me()]),
        ]);
    }

    /** The printable statement of one PAID line of the signed-in employee. */
    public static function statement(): void
    {
        self::gate();
        $id = self::me();
        $rows = Db::all(
            "SELECT p.*, e.code, e.first_name, e.last_name, e.position, e.national_id, e.hire_date, d.name AS dept, u.full_name AS paid_by_name
               FROM payments p JOIN employees e ON e.id = p.employee_id LEFT JOIN departments d ON d.id = e.department_id LEFT JOIN users u ON u.id = p.paid_by
              WHERE p.status = 'paid' AND p.employee_id = ? AND p.id = ?",
            [$id, (int) qs('id')]
        );
        if ($rows === []) {
            flash('err', t('payroll.err_nostatement'));
            redirect('me/payments');
        }
        View::render('payroll/statement', [
            'title' => t('payroll.statement'), 'rows' => $rows, 'company' => Settings::get('company_name'), 'printPage' => true, 'backUrl' => url('me/payments'),
            'hints' => [(int) $rows[0]['id'] => PayrollService::attendanceHint($id, $rows[0]['period'])],
        ], 'layout_plain');
    }

    public static function pin(): void
    {
        self::gate();
        self::page('portal/pin', 'pin');
    }

    public static function savePin(): void
    {
        self::gate();
        $id = self::me();
        $hash = (string) Db::val('SELECT pin_hash FROM employees WHERE id = ?', [$id]);
        $new = (string) ($_POST['new_pin'] ?? '');
        if (!password_verify((string) ($_POST['current_pin'] ?? ''), $hash)) {
            flash('err', t('portal.err_current_pin'));
        } elseif (!preg_match('/^\d{6,8}$/', $new)) {
            flash('err', t('employees.err_pin'));
        } elseif ($new !== (string) ($_POST['new_pin2'] ?? '')) {
            flash('err', t('portal.err_pin_match'));
        } elseif (password_verify($new, $hash)) {
            flash('err', t('portal.err_same_pin'));
        } else {
            $newHash = Auth::hash($new);
            Db::exec('UPDATE employees SET pin_hash = ?, pin_temp = NULL WHERE id = ?', [$newHash, $id]);
            $_SESSION['emp_pv'] = substr(hash('sha256', $newHash), 0, 16);
            Audit::log('portal.pin', 'employee', $id);
            flash('ok', t('employees.pin_set'));
        }
        redirect('me/pin');
    }
}
