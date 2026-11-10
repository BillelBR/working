<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Db;
use App\Core\View;
use App\Services\AttendanceService;
use App\Services\LeaveService;

final class LeaveController
{
    public const TYPES = LeaveService::TYPES;

    public static function index(): void
    {
        $year = (int) qs('year', date('Y'));
        $rows = Db::all(
            "SELECT l.*, e.first_name, e.last_name, e.code FROM leaves l JOIN employees e ON e.id = l.employee_id
              WHERE l.status <> 'pending' AND l.start_date <= ? AND l.end_date >= ? ORDER BY l.start_date DESC, l.id DESC LIMIT 300",
            [$year . '-12-31', $year . '-01-01']
        );
        $pending = Db::all(
            "SELECT l.*, e.first_name, e.last_name, e.code FROM leaves l JOIN employees e ON e.id = l.employee_id WHERE l.status = 'pending' ORDER BY l.start_date, l.id"
        );
        foreach ($pending as &$p) {
            $p['days'] = LeaveService::days($p['start_date'], $p['end_date']);
            $p['balance'] = $p['type'] === 'annual' ? LeaveService::balance((int) $p['employee_id'], (int) substr($p['start_date'], 0, 4)) : null;
        }
        unset($p);
        View::render('leaves/index', [
            'title' => t('nav.leaves'), 'active' => 'leaves', 'rows' => $rows, 'pending' => $pending, 'year' => $year,
            'employees' => Db::all("SELECT id, code, first_name, last_name FROM employees WHERE status = 'active' ORDER BY first_name, last_name"),
        ]);
    }

    /** HR records a leave directly: it is approved at once. */
    public static function save(): void
    {
        $emp = (int) post('employee_id');
        $type = post('type');
        $from = post('start_date');
        $to = post('end_date') ?: $from;
        $err = Db::val('SELECT 1 FROM employees WHERE id = ?', [$emp]) ? LeaveService::check($emp, $type, $from, $to, false) : 'leaves.err';
        if ($err !== '') {
            flash('err', t($err));
            redirect('leaves');
        }
        $id = Db::insert(
            "INSERT INTO leaves (employee_id, type, start_date, end_date, status, reason, decided_by, decided_at, requested_by_employee, created_at) VALUES (?, ?, ?, ?, 'approved', ?, ?, ?, 0, ?)",
            [$emp, $type, $from, $to, mb_substr(post('reason'), 0, 255) ?: null, Auth::id(), date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]
        );
        AttendanceService::recalcRange($emp, $from, min($to, date('Y-m-d')));
        Audit::log('leave.add', 'leave', $id, ['employee' => $emp, 'type' => $type, 'from' => $from, 'to' => $to]);
        flash('ok', t('leaves.saved'));
        redirect('leaves?year=' . substr($from, 0, 4));
    }

    /** Approve or reject a request that an employee made on the portal. */
    public static function decide(): void
    {
        $approve = post('decision') === 'approve';
        $err = LeaveService::decide((int) post('id'), $approve, post('note'));
        flash($err === '' ? 'ok' : 'err', t($err === '' ? ($approve ? 'leaves.approved' : 'leaves.rejected') : $err));
        redirect('leaves');
    }

    public static function delete(): void
    {
        $id = (int) post('id');
        $l = Db::one('SELECT * FROM leaves WHERE id = ?', [$id]);
        if ($l) {
            Db::exec('DELETE FROM leaves WHERE id = ?', [$id]);
            AttendanceService::recalcRange((int) $l['employee_id'], $l['start_date'], min($l['end_date'], date('Y-m-d')));
            Audit::log('leave.delete', 'leave', $id, ['employee' => $l['employee_id'], 'from' => $l['start_date'], 'to' => $l['end_date'], 'status' => $l['status']]);
            flash('ok', t('leaves.deleted'));
        }
        redirect('leaves');
    }
}
