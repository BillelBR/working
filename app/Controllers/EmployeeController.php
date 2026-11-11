<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Db;
use App\Core\View;
use App\Services\AttendanceService;
use App\Services\PunchService;

final class EmployeeController
{
    public static function index(): void
    {
        $q = qs('q');
        $dep = (int) qs('dep');
        $status = qs('status', 'active');
        $where = [];
        $args = [];
        if ($q !== '') {
            $where[] = "(e.code LIKE ? OR e.first_name LIKE ? OR e.last_name LIKE ? OR CONCAT(e.first_name, ' ', e.last_name) LIKE ? OR e.phone LIKE ?)";
            $like = '%' . addcslashes($q, '%_\\') . '%';
            array_push($args, $like, $like, $like, $like, $like);
        }
        if ($dep > 0) {
            $where[] = 'e.department_id = ?';
            $args[] = $dep;
        }
        if (in_array($status, ['active', 'suspended', 'inactive'], true)) {
            $where[] = 'e.status = ?';
            $args[] = $status;
        }
        $rows = Db::all(
            'SELECT e.*, d.name AS dept, s.name AS shift_name, s.color AS shift_color, a.status AS today, a.first_in, a.late_minutes
               FROM employees e
               LEFT JOIN departments d ON d.id = e.department_id
               LEFT JOIN shifts s ON s.id = e.shift_id
               LEFT JOIN attendance_days a ON a.employee_id = e.id AND a.work_date = ?'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY e.first_name, e.last_name LIMIT 500',
            array_merge([date('Y-m-d')], $args)
        );
        // the number on every status button: same search and department, whatever the status chosen
        $cw = array_filter($where, static fn (string $w): bool => !str_starts_with($w, 'e.status'));
        $counts = ['all' => 0, 'active' => 0, 'suspended' => 0, 'inactive' => 0];
        $cargs = $q !== '' ? array_slice($args, 0, 5) : [];
        if ($dep > 0) {
            $cargs[] = $dep;
        }
        foreach (Db::all('SELECT e.status AS st, COUNT(*) AS n FROM employees e' . ($cw ? ' WHERE ' . implode(' AND ', $cw) : '') . ' GROUP BY e.status', $cargs) as $c) {
            $counts[$c['st']] = (int) $c['n'];
            $counts['all'] += (int) $c['n'];
        }
        View::render('employees/index', [
            'counts' => $counts,
            'title' => t('nav.employees'), 'active' => 'employees', 'rows' => $rows, 'q' => $q, 'dep' => $dep, 'status' => $status,
            'departments' => Db::all('SELECT d.*, (SELECT COUNT(*) FROM employees e WHERE e.department_id = d.id) AS n FROM departments d ORDER BY d.name'),
        ]);
    }

    public static function form(): void
    {
        $id = (int) qs('id');
        $emp = $id ? Db::one('SELECT * FROM employees WHERE id = ?', [$id]) : null;
        if ($id && !$emp) {
            http_response_code(404);
            redirect('employees');
        }
        $nextCode = (string) (1 + (int) Db::val("SELECT COALESCE(MAX(CAST(code AS UNSIGNED)), 0) FROM employees WHERE code REGEXP '^[0-9]+$'"));
        if (!$emp && preg_match('/^[A-Za-z0-9_.-]{1,30}$/', qs('code'))) {
            $nextCode = qs('code');                        // coming from "punches of an unknown device user"
        }
        View::render('employees/form', [
            'title' => $emp ? t('employees.edit') : t('employees.new'), 'active' => 'employees',
            'e' => $emp ?: ['id' => 0, 'code' => $nextCode, 'first_name' => '', 'last_name' => '', 'department_id' => null, 'position' => '', 'phone' => '', 'email' => '',
                'national_id' => '', 'hire_date' => date('Y-m-d'), 'end_date' => null, 'shift_id' => Db::val('SELECT id FROM shifts WHERE active = 1 ORDER BY id LIMIT 1'),
                'base_salary' => '0', 'status' => 'active', 'notes' => '', 'pin_hash' => null],
            'departments' => Db::all('SELECT * FROM departments ORDER BY name'),
            'shifts' => Db::all('SELECT id, name, start_time, end_time FROM shifts WHERE active = 1 ORDER BY name'),
            'errors' => $_SESSION['form_errors'] ?? [], 'old' => $_SESSION['form_old'] ?? null,
        ]);
        unset($_SESSION['form_errors'], $_SESSION['form_old']);
    }

    public static function save(): void
    {
        $id = (int) post('id');
        $code = post('code');
        $first = post('first_name');
        $last = post('last_name');
        $errors = [];
        if (!preg_match('/^[A-Za-z0-9_.-]{1,30}$/', $code)) {
            $errors['code'] = t('employees.err_code');
        } elseif ((int) Db::val('SELECT COUNT(*) FROM employees WHERE code = ? AND id <> ?', [$code, $id]) > 0) {
            $errors['code'] = t('employees.err_code_used');
        }
        if ($first === '' || mb_strlen($first) > 80) {
            $errors['first_name'] = t('err.required');
        }
        if ($last === '' || mb_strlen($last) > 80) {
            $errors['last_name'] = t('err.required');
        }
        $hire = post('hire_date');
        $end = post('end_date');
        foreach (['hire_date' => $hire, 'end_date' => $end] as $k => $v) {
            if ($v !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                $errors[$k] = t('err.date');
            }
        }
        $salary = str_replace([' ', ','], ['', '.'], post('base_salary', '0'));
        if (!is_numeric($salary) || (float) $salary < 0 || (float) $salary > 99999999) {
            $errors['base_salary'] = t('err.number');
        }
        $pin = (string) ($_POST['pin'] ?? '');
        if ($pin !== '' && !preg_match('/^\d{6,8}$/', $pin)) {
            $errors['pin'] = t('employees.err_pin');
        }
        $email = post('email');
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = t('err.email');
        }
        $status = in_array(post('status'), ['inactive', 'suspended'], true) ? post('status') : 'active';
        $dep = (int) post('department_id') ?: null;
        $newDep = post('new_department');
        $shift = (int) post('shift_id') ?: null;
        if ($errors) {
            $_SESSION['form_errors'] = $errors;
            $_SESSION['form_old'] = $_POST;
            redirect('employees/edit' . ($id ? '?id=' . $id : ''));
        }
        if ($newDep !== '') {
            Db::exec('INSERT IGNORE INTO departments (name) VALUES (?)', [mb_substr($newDep, 0, 100)]);
            $dep = (int) Db::val('SELECT id FROM departments WHERE name = ?', [mb_substr($newDep, 0, 100)]);
        }
        $now = date('Y-m-d H:i:s');
        $vals = [$code, $first, $last, $dep, post('position') ?: null, post('phone') ?: null, $email ?: null, post('national_id') ?: null,
            $hire ?: null, $end ?: null, $shift, (float) $salary, $status, post('notes') ?: null];
        if ($id) {
            $old = Db::one('SELECT code, shift_id, status, status_note, status_until FROM employees WHERE id = ?', [$id]);
            Db::exec('UPDATE employees SET code=?, first_name=?, last_name=?, department_id=?, position=?, phone=?, email=?, national_id=?, hire_date=?, end_date=?, shift_id=?, base_salary=?, status=?, notes=?, updated_at=? WHERE id=?', array_merge($vals, [$now, $id]));
            if ($status === 'active') {
                Db::exec('UPDATE employees SET status_note = NULL, status_until = NULL WHERE id = ?', [$id]);
            }
            if ($old && $old['status'] !== $status) {
                \App\Services\EmployeeService::syncSuspension($id, $old['status'], $status, null, null);
            }
            Audit::log('employee.update', 'employee', $id, ['code' => $code]);
        } else {
            $isNew = true;
            $id = Db::insert('INSERT INTO employees (code, first_name, last_name, department_id, position, phone, email, national_id, hire_date, end_date, shift_id, base_salary, status, notes, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', array_merge($vals, [$now, $now]));
            Audit::log('employee.create', 'employee', $id, ['code' => $code]);
        }
        if ($pin !== '') {
            Db::exec('UPDATE employees SET pin_hash = ?, pin_temp = NULL WHERE id = ?', [Auth::hash($pin), $id]);
            Audit::log('employee.pin', 'employee', $id);
        }
        PunchService::relink();
        AttendanceService::recalcRange($id, date('Y-m-d', strtotime('-35 days')), date('Y-m-d'));
        $isNew = $isNew ?? false;
        flash('ok', t('employees.saved'));
        if ($isNew) {
            if ($pin === '' && \App\Core\Settings::bool('portal_enabled')) {
                \App\Services\AccessService::issue($id);
            }
            redirect('employees/welcome?id=' . $id);
        }
        redirect('employees/view?id=' . $id);
    }

    public static function pin(): void
    {
        $id = (int) post('id');
        $pin = (string) ($_POST['pin'] ?? '');
        if (!preg_match('/^\d{6,8}$/', $pin)) {
            flash('err', t('employees.err_pin'));
        } elseif (Db::val('SELECT 1 FROM employees WHERE id = ?', [$id])) {
            Db::exec('UPDATE employees SET pin_hash = ?, pin_temp = NULL WHERE id = ?', [Auth::hash($pin), $id]);
            Audit::log('employee.pin', 'employee', $id);
            flash('ok', t('employees.pin_set'));
        }
        redirect('employees/view?id=' . $id);
    }

    /** active / suspended (for a while, optional reason and last day) / inactive (left or dismissed, optional reason and date). */
    public static function status(): void
    {
        $id = (int) post('id');
        $to = post('to', 'toggle');
        $emp = Db::one('SELECT status, end_date FROM employees WHERE id = ?', [$id]);
        if (!$emp) {
            redirect('employees');
        }
        if ($to === 'toggle') {                                    // older forms: one button
            $to = $emp['status'] === 'active' ? 'inactive' : 'active';
        }
        if (!in_array($to, ['active', 'suspended', 'inactive'], true)) {
            redirect('employees/view?id=' . $id);
        }
        $note = mb_substr(post('note'), 0, 255) ?: null;
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', post('date')) && strtotime(post('date')) !== false ? post('date') : null;
        $now = date('Y-m-d H:i:s');
        if ($to === 'active') {
            Db::exec("UPDATE employees SET status = 'active', end_date = NULL, status_note = NULL, status_until = NULL, updated_at = ? WHERE id = ?", [$now, $id]);
        } elseif ($to === 'suspended') {
            if ($date !== null && $date < date('Y-m-d')) {
                flash('err', t('employees.err_until'));
                redirect('employees/view?id=' . $id);
            }
            Db::exec("UPDATE employees SET status = 'suspended', status_note = ?, status_until = ?, updated_at = ? WHERE id = ?", [$note, $date, $now, $id]);
        } else {
            Db::exec("UPDATE employees SET status = 'inactive', end_date = COALESCE(?, end_date, ?), status_note = ?, status_until = NULL, updated_at = ? WHERE id = ?", [$date, date('Y-m-d'), $note, $now, $id]);
        }
        \App\Services\EmployeeService::syncSuspension($id, $emp['status'], $to, $note, $to === 'suspended' ? $date : null);
        Audit::log('employee.status', 'employee', $id, ['from' => $emp['status'], 'to' => $to, 'reason' => $note, 'date' => $date]);
        flash('ok', t('employees.saved'));
        redirect('employees/view?id=' . $id);
    }

    public static function department(): void
    {
        $action = post('action');
        $name = mb_substr(post('name'), 0, 100);
        if ($action === 'add' && $name !== '') {
            Db::exec('INSERT IGNORE INTO departments (name) VALUES (?)', [$name]);
            Audit::log('department.add', 'department', null, ['name' => $name]);
        } elseif ($action === 'delete') {
            $id = (int) post('id');
            Db::exec('UPDATE employees SET department_id = NULL WHERE department_id = ?', [$id]);
            Db::exec('DELETE FROM departments WHERE id = ?', [$id]);
            Audit::log('department.delete', 'department', $id);
        }
        redirect('employees');
    }

    public static function show(): void
    {
        $id = (int) qs('id');
        $e = Db::one('SELECT e.*, d.name AS dept, s.name AS shift_name FROM employees e LEFT JOIN departments d ON d.id = e.department_id LEFT JOIN shifts s ON s.id = e.shift_id WHERE e.id = ?', [$id]);
        if (!$e) {
            redirect('employees');
        }
        $from = date('Y-m-01');
        $sum = Db::one(
            "SELECT COALESCE(SUM(status = 'present'), 0) AS present, COALESCE(SUM(status = 'absent'), 0) AS absent, COALESCE(SUM(late_minutes > 0), 0) AS late_days,
                    COALESCE(SUM(late_minutes), 0) AS late_min, COALESCE(SUM(overtime_minutes), 0) AS overtime, COALESCE(SUM(worked_minutes), 0) AS worked, COALESCE(SUM(status = 'leave'), 0) AS leave_days
               FROM attendance_days WHERE employee_id = ? AND work_date >= ?",
            [$id, $from]
        );
        View::render('employees/view', [
            'title' => trim($e['first_name'] . ' ' . $e['last_name']), 'active' => 'employees', 'e' => $e, 'sum' => $sum,
            'days' => Db::all('SELECT a.*, s.name AS shift_name FROM attendance_days a LEFT JOIN shifts s ON s.id = a.shift_id WHERE a.employee_id = ? ORDER BY a.work_date DESC LIMIT 31', [$id]),
            'payments' => Db::all('SELECT * FROM payments WHERE employee_id = ? ORDER BY period DESC LIMIT 12', [$id]),
            'leaves' => Db::all('SELECT * FROM leaves WHERE employee_id = ? ORDER BY start_date DESC LIMIT 8', [$id]),
        ]);
    }
}
