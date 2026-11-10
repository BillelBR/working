<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Db;
use App\Core\View;
use App\Services\AttendanceService;

final class LeaveController
{
    public const TYPES = ['annual', 'sick', 'unpaid', 'maternity', 'other'];

    public static function index(): void
    {
        $year = (int) qs('year', date('Y'));
        $rows = Db::all(
            'SELECT l.*, e.first_name, e.last_name, e.code FROM leaves l JOIN employees e ON e.id = l.employee_id
              WHERE l.start_date <= ? AND l.end_date >= ? ORDER BY l.start_date DESC, l.id DESC LIMIT 300',
            [$year . '-12-31', $year . '-01-01']
        );
        View::render('leaves/index', [
            'title' => t('nav.leaves'), 'active' => 'leaves', 'rows' => $rows, 'year' => $year,
            'employees' => Db::all("SELECT id, code, first_name, last_name FROM employees WHERE status = 'active' ORDER BY first_name, last_name"),
        ]);
    }

    public static function save(): void
    {
        $emp = (int) post('employee_id');
        $type = post('type');
        $from = post('start_date');
        $to = post('end_date') ?: $from;
        if (!Db::val('SELECT 1 FROM employees WHERE id = ?', [$emp]) || !in_array($type, self::TYPES, true)
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) || $to < $from || strtotime($to) - strtotime($from) > 400 * 86400) {
            flash('err', t('leaves.err'));
            redirect('leaves');
        }
        $id = Db::insert(
            "INSERT INTO leaves (employee_id, type, start_date, end_date, status, reason, decided_by, created_at) VALUES (?, ?, ?, ?, 'approved', ?, ?, ?)",
            [$emp, $type, $from, $to, mb_substr(post('reason'), 0, 255) ?: null, Auth::id(), date('Y-m-d H:i:s')]
        );
        AttendanceService::recalcRange($emp, $from, min($to, date('Y-m-d')));
        Audit::log('leave.add', 'leave', $id, ['employee' => $emp, 'type' => $type, 'from' => $from, 'to' => $to]);
        flash('ok', t('leaves.saved'));
        redirect('leaves?year=' . substr($from, 0, 4));
    }

    public static function delete(): void
    {
        $id = (int) post('id');
        $l = Db::one('SELECT * FROM leaves WHERE id = ?', [$id]);
        if ($l) {
            Db::exec('DELETE FROM leaves WHERE id = ?', [$id]);
            AttendanceService::recalcRange((int) $l['employee_id'], $l['start_date'], min($l['end_date'], date('Y-m-d')));
            Audit::log('leave.delete', 'leave', $id, ['employee' => $l['employee_id'], 'from' => $l['start_date'], 'to' => $l['end_date']]);
            flash('ok', t('leaves.deleted'));
        }
        redirect('leaves');
    }
}
