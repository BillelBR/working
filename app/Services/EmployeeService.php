<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\Db;
use App\Core\Settings;

/** Rules about the state of an employee. */
final class EmployeeService
{
    /**
     * Keeps the suspension periods in step with a change of status (from the status buttons or from the edit form), then recalculates the recent days
     * so that the days of a suspension stop showing as absences.
     */
    public static function syncSuspension(int $id, string $from, string $to, ?string $note, ?string $until): void
    {
        $today = date('Y-m-d');
        $open = Db::one('SELECT id, start_date FROM employee_suspensions WHERE employee_id = ? AND end_date IS NULL OR (employee_id = ? AND end_date >= ?) ORDER BY id DESC LIMIT 1', [$id, $id, $today]);
        if ($to === 'suspended') {
            if ($open) {
                Db::exec('UPDATE employee_suspensions SET end_date = ?, note = ? WHERE id = ?', [$until, $note, $open['id']]);
            } else {
                Db::exec('INSERT INTO employee_suspensions (employee_id, start_date, end_date, note, created_at) VALUES (?, ?, ?, ?, ?)', [$id, $today, $until, $note, date('Y-m-d H:i:s')]);
            }
        } elseif ($open) {                                         // reactivated or ended: the suspension stops yesterday (or never was, if it began today)
            if ($open['start_date'] >= $today) {
                Db::exec('DELETE FROM employee_suspensions WHERE id = ?', [$open['id']]);
            } else {
                Db::exec('UPDATE employee_suspensions SET end_date = ? WHERE id = ?', [date('Y-m-d', strtotime('-1 day')), $open['id']]);
            }
        }
        if ($from !== $to || $to === 'suspended') {
            AttendanceService::recalcRange($id, date('Y-m-d', strtotime('-35 days')), $today);
        }
    }

    /** A suspension with an end date ends by itself the day after that date. Checked once a day, on the first request. */
    public static function expireSuspensions(): void
    {
        $today = date('Y-m-d');
        if (Settings::get('susp_checked') === $today) {
            return;
        }
        Settings::set('susp_checked', $today);
        $rows = Db::all("SELECT id FROM employees WHERE status = 'suspended' AND status_until IS NOT NULL AND status_until < ?", [$today]);
        foreach ($rows as $r) {
            Db::exec("UPDATE employees SET status = 'active', status_note = NULL, status_until = NULL, updated_at = ? WHERE id = ?", [date('Y-m-d H:i:s'), $r['id']]);
            Db::exec('UPDATE employee_suspensions SET end_date = COALESCE(end_date, ?) WHERE employee_id = ? AND end_date IS NULL', [date('Y-m-d', strtotime('-1 day')), $r['id']]);
            Audit::log('employee.status', 'employee', $r['id'], ['to' => 'active', 'reason' => 'suspension ended']);
        }
    }
}
