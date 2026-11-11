<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Db;
use App\Core\Settings;
use App\Core\View;
use App\Services\AttendanceService;
use App\Services\PayrollService;

final class DashboardController
{
    /** Numbers shown on the cards, also served as JSON so the page refreshes itself. */
    public static function stats(): array
    {
        $today = date('Y-m-d');
        $active = (int) Db::val("SELECT COUNT(*) FROM employees WHERE status = 'active'");
        $rows = Db::all(
            "SELECT a.status, a.first_in, a.last_out, a.late_minutes
               FROM attendance_days a JOIN employees e ON e.id = a.employee_id
              WHERE a.work_date = ? AND e.status = 'active'",
            [$today]
        );
        $arrived = 0;
        $left = 0;
        $late = 0;
        $absent = 0;
        $leave = 0;
        $expected = 0;
        foreach ($rows as $r) {
            if (in_array($r['status'], ['present', 'pending', 'incomplete'], true) && $r['first_in'] !== null) {
                $arrived++;
                if ($r['last_out'] !== null) {
                    $left++;
                }
                if ((int) $r['late_minutes'] > 0) {
                    $late++;
                }
            }
            if ($r['status'] === 'absent') {
                $absent++;
            }
            if ($r['status'] === 'leave') {
                $leave++;
            }
            if (!in_array($r['status'], ['off', 'holiday', 'leave'], true)) {
                $expected++;
            }
        }
        $notYet = max(0, $expected - $arrived - $absent);
        return [
            'active' => $active, 'expected' => $expected, 'arrived' => $arrived, 'left' => $left, 'late' => $late,
            'absent' => $absent, 'leave' => $leave, 'not_yet' => $notYet,
            'inside' => max(0, $arrived - $left),
        ];
    }

    public static function recent(int $limit = 12): array
    {
        return Db::all(
            "SELECT p.id, p.punched_at, p.method, p.direction, p.device_user_id, e.first_name, e.last_name, d.name AS device
               FROM punches p LEFT JOIN employees e ON e.id = p.employee_id LEFT JOIN devices d ON d.id = p.device_id
              WHERE p.punched_at >= ? ORDER BY p.punched_at DESC, p.id DESC LIMIT " . (int) $limit,
            [date('Y-m-d 00:00:00', strtotime('-1 day'))]
        );
    }

    public static function week(): array
    {
        $out = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-$i days"));
            $r = Db::one(
                "SELECT COALESCE(SUM(status IN ('present','incomplete')), 0) AS present, COALESCE(SUM(status = 'absent'), 0) AS absent, COALESCE(SUM(late_minutes > 0), 0) AS late
                   FROM attendance_days WHERE work_date = ?",
                [$d]
            );
            $out[] = ['date' => $d, 'present' => (int) $r['present'], 'absent' => (int) $r['absent'], 'late' => (int) $r['late']];
        }
        return $out;
    }

    public static function index(): void
    {
        PayrollService::generateDue();
        AttendanceService::refreshRecent();
        $overdue = (int) Db::val("SELECT COUNT(*) FROM payments WHERE status = 'due' AND due_date < ?", [date('Y-m-d')]);
        $dueToday = (int) Db::val("SELECT COUNT(*) FROM payments WHERE status = 'due' AND due_date = ?", [date('Y-m-d')]);
        $unmatched = (int) Db::val('SELECT COUNT(DISTINCT device_user_id) FROM punches WHERE employee_id IS NULL');
        $pending = (int) Db::val('SELECT COUNT(*) FROM devices WHERE approved = 0');
        $offline = (int) Db::val("SELECT COUNT(*) FROM devices WHERE approved = 1 AND enabled = 1 AND protocol = 'adms' AND (last_seen IS NULL OR last_seen < ?)", [date('Y-m-d H:i:s', time() - 900)]);
        $noShift = (int) Db::val("SELECT COUNT(*) FROM employees WHERE status = 'active' AND shift_id IS NULL");
        $blocked = (int) Db::val("SELECT COUNT(*) FROM gate_log WHERE result IN ('suspended', 'left') AND at >= ?", [date('Y-m-d 00:00:00')]);
        $missing = (int) Db::val("SELECT COUNT(*) FROM attendance_days WHERE status = 'incomplete' AND work_date >= ?", [date('Y-m-d', strtotime('-7 days'))]);
        View::render('dashboard/index', [
            'title' => t('nav.dashboard'), 'active' => 'dashboard',
            'stats' => self::stats(), 'recent' => self::recent(), 'week' => self::week(),
            'alerts' => compact('overdue', 'dueToday', 'unmatched', 'pending', 'offline', 'noShift', 'missing', 'blocked') + ['leaveRequests' => \App\Services\LeaveService::pendingCount()],
        ]);
    }

    public static function live(): void
    {
        AttendanceService::refreshRecent();
        $recent = array_map(static fn (array $r): array => [
            'time' => fmt_time($r['punched_at']),
            'name' => $r['first_name'] !== null ? trim($r['first_name'] . ' ' . $r['last_name']) : '#' . $r['device_user_id'],
            'known' => $r['first_name'] !== null,
            'method' => t('method.' . $r['method']),
            'direction' => $r['direction'],
            'source' => punch_source($r),
        ], self::recent());
        json_out(['ok' => true, 'stats' => self::stats(), 'recent' => $recent, 'time' => date('H:i:s')]);
    }
}
