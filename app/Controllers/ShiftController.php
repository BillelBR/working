<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Db;
use App\Core\View;
use App\Services\AttendanceService;

final class ShiftController
{
    public static function index(): void
    {
        View::render('shifts/index', [
            'title' => t('nav.shifts'), 'active' => 'shifts',
            'shifts' => Db::all('SELECT s.*, (SELECT COUNT(*) FROM employees e WHERE e.shift_id = s.id AND e.status = \'active\') AS n FROM shifts s ORDER BY s.active DESC, s.start_time, s.name'),
            'employees' => Db::all("SELECT id, code, first_name, last_name FROM employees WHERE status = 'active' ORDER BY first_name, last_name"),
            'overrides' => Db::all(
                'SELECT o.employee_id, o.work_date, o.shift_id, e.first_name, e.last_name, e.code, s.name AS shift_name
                   FROM employee_schedule o JOIN employees e ON e.id = o.employee_id LEFT JOIN shifts s ON s.id = o.shift_id
                  WHERE o.work_date >= ? ORDER BY o.work_date, e.first_name LIMIT 60',
                [date('Y-m-d', strtotime('-7 days'))]
            ),
        ]);
    }

    private static function time(string $v): ?string
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v . ':00' : null;
    }

    public static function save(): void
    {
        $id = (int) post('id');
        $name = mb_substr(post('name'), 0, 80);
        $start = self::time(post('start_time'));
        $end = self::time(post('end_time'));
        $days = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['workdays'] ?? [])), static fn (int $d): bool => $d >= 0 && $d <= 6)));
        sort($days);
        $break = max(0, min(600, (int) post('break_minutes')));
        $graceLate = max(0, min(240, (int) post('grace_late')));
        $graceEarly = max(0, min(240, (int) post('grace_early')));
        $otMin = max(0, min(600, (int) post('overtime_min')));
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', post('color')) ? post('color') : '#4f46e5';
        if ($name === '' || $start === null || $end === null || $start === $end || $days === []) {
            flash('err', t('shifts.err'));
            redirect('shifts');
        }
        $vals = [$name, $start, $end, $break, $graceLate, $graceEarly, implode(',', $days), post('overtime_enabled') === '1' ? 1 : 0, $otMin, $color, post('active', '1') === '0' ? 0 : 1];
        if ($id) {
            Db::exec('UPDATE shifts SET name=?, start_time=?, end_time=?, break_minutes=?, grace_late=?, grace_early=?, workdays=?, overtime_enabled=?, overtime_min=?, color=?, active=? WHERE id=?', array_merge($vals, [$id]));
            AttendanceService::forgetShifts();
            AttendanceService::recalcAll(date('Y-m-d', strtotime('-35 days')), date('Y-m-d'));
        } else {
            $id = Db::insert('INSERT INTO shifts (name, start_time, end_time, break_minutes, grace_late, grace_early, workdays, overtime_enabled, overtime_min, color, active) VALUES (?,?,?,?,?,?,?,?,?,?,?)', $vals);
        }
        Audit::log('shift.save', 'shift', $id, ['name' => $name]);
        flash('ok', t('shifts.saved'));
        redirect('shifts');
    }

    public static function delete(): void
    {
        $id = (int) post('id');
        if ((int) Db::val('SELECT COUNT(*) FROM employees WHERE shift_id = ?', [$id]) > 0) {
            flash('err', t('shifts.err_used'));
        } else {
            Db::exec('DELETE FROM shifts WHERE id = ?', [$id]);
            AttendanceService::forgetShifts();
            Audit::log('shift.delete', 'shift', $id);
            flash('ok', t('shifts.deleted'));
        }
        redirect('shifts');
    }

    /** A different shift, or a day off, for one employee between two dates (rotating schedules, swaps, exceptions). */
    public static function schedule(): void
    {
        $emp = (int) post('employee_id');
        $from = post('from');
        $to = post('to') ?: $from;
        $shift = post('shift_id');
        $clear = post('mode') === 'clear';
        if (!Db::val('SELECT 1 FROM employees WHERE id = ?', [$emp]) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) || $to < $from
            || strtotime($to) - strtotime($from) > 92 * 86400 || (!$clear && $shift !== 'off' && !Db::val('SELECT 1 FROM shifts WHERE id = ?', [(int) $shift]))) {
            flash('err', t('shifts.err_schedule'));
            redirect('shifts');
        }
        for ($d = strtotime($from); $d <= strtotime($to); $d = strtotime('+1 day', $d)) {
            $date = date('Y-m-d', $d);
            if ($clear) {
                Db::exec('DELETE FROM employee_schedule WHERE employee_id = ? AND work_date = ?', [$emp, $date]);
            } else {
                Db::exec('INSERT INTO employee_schedule (employee_id, work_date, shift_id) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE shift_id = VALUES(shift_id)', [$emp, $date, $shift === 'off' ? null : (int) $shift]);
            }
        }
        AttendanceService::recalcRange($emp, $from, min($to, date('Y-m-d')));
        Audit::log('schedule.set', 'employee', $emp, ['from' => $from, 'to' => $to, 'shift' => $clear ? 'cleared' : $shift]);
        flash('ok', t('shifts.schedule_saved'));
        redirect('shifts');
    }
}
