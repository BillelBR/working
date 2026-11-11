<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Db;
use App\Core\View;
use App\Services\AttendanceService;
use App\Services\PunchService;

final class AttendanceController
{
    private static function date(string $v, string $default): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false ? $v : $default;
    }

    public static function daily(): void
    {
        $today = date('Y-m-d');
        $date = self::date(qs('date'), $today);
        if ($date > $today) {
            $date = $today;
        }
        if ($date === $today) {
            AttendanceService::refreshRecent();
        } else {
            $missing = (int) Db::val(
                "SELECT COUNT(*) FROM employees e WHERE (e.hire_date IS NULL OR e.hire_date <= ?) AND (e.end_date IS NULL OR e.end_date >= ?)
                   AND NOT EXISTS (SELECT 1 FROM attendance_days a WHERE a.employee_id = e.id AND a.work_date = ?)",
                [$date, $date, $date]
            );
            if ($missing > 0) {
                AttendanceService::recalcAll($date, $date);
            }
        }
        $dep = (int) qs('dep');
        $filter = qs('f');
        $args = [$date, $date, $date];
        $sql = "SELECT e.id, e.code, e.first_name, e.last_name, d.name AS dept, a.status, a.first_in, a.last_out, a.punch_count, a.worked_minutes, a.late_minutes, a.early_minutes,
                       a.overtime_minutes, a.anomalies, a.manual, a.note, s.name AS shift_name, s.start_time, s.end_time
                  FROM employees e
                  LEFT JOIN departments d ON d.id = e.department_id
                  LEFT JOIN attendance_days a ON a.employee_id = e.id AND a.work_date = ?
                  LEFT JOIN shifts s ON s.id = a.shift_id
                 WHERE (e.hire_date IS NULL OR e.hire_date <= ?) AND (e.end_date IS NULL OR e.end_date >= ?)";
        if ($dep > 0) {
            $sql .= ' AND e.department_id = ?';
            $args[] = $dep;
        }
        if ($filter === 'late') {
            $sql .= ' AND a.late_minutes > 0';
        } elseif ($filter === 'present') {                  // someone who punched in and is still at work counts as present, as the list shows him
            $sql .= " AND (a.status = 'present' OR (a.status = 'pending' AND a.first_in IS NOT NULL))";
        } elseif ($filter === 'pending') {
            $sql .= " AND a.status = 'pending' AND a.first_in IS NULL";
        } elseif (in_array($filter, ['absent', 'leave', 'incomplete', 'off', 'holiday'], true)) {
            $sql .= ' AND a.status = ?';
            $args[] = $filter;
        }
        $rows = Db::all($sql . ' ORDER BY e.first_name, e.last_name', $args);
        // the number on every status button (same date and department, whatever the status chosen)
        $counts = ['' => 0, 'late' => 0];
        foreach (Db::all(
            "SELECT CASE WHEN a.status = 'pending' THEN IF(a.first_in IS NULL, 'pending', 'present') ELSE a.status END AS st, COUNT(*) AS n, SUM(a.late_minutes > 0) AS late
               FROM employees e LEFT JOIN attendance_days a ON a.employee_id = e.id AND a.work_date = ?
              WHERE (e.hire_date IS NULL OR e.hire_date <= ?) AND (e.end_date IS NULL OR e.end_date >= ?)" . ($dep > 0 ? ' AND e.department_id = ' . $dep : '') . ' GROUP BY st',
            [$date, $date, $date]
        ) as $c) {
            if ($c['st'] !== null) {
                $counts[$c['st']] = ($counts[$c['st']] ?? 0) + (int) $c['n'];
            }
            $counts[''] += (int) $c['n'];
            $counts['late'] += (int) $c['late'];
        }
        View::render('attendance/daily', [
            'counts' => $counts,
            'title' => t('nav.attendance'), 'active' => 'attendance', 'date' => $date, 'rows' => $rows, 'dep' => $dep, 'filter' => $filter,
            'departments' => Db::all('SELECT * FROM departments ORDER BY name'),
            'holiday' => Db::val('SELECT name FROM holidays WHERE holiday_date = ?', [$date]),
        ]);
    }

    /** Manual correction of one day: kept as it is until somebody recalculates with "force". */
    public static function edit(): void
    {
        $emp = (int) post('employee_id');
        $date = self::date(post('date'), '');
        $status = post('status');
        $note = mb_substr(post('note'), 0, 255);
        if (!Db::val('SELECT 1 FROM employees WHERE id = ?', [$emp]) || $date === '' || $date > date('Y-m-d')
            || !in_array($status, ['present', 'absent', 'leave', 'off', 'holiday', 'incomplete'], true) || $note === '') {
            flash('err', t('attendance.err_edit'));
            redirect('attendance?date=' . $date);
        }
        $m = static fn (string $k): int => max(0, min(1440, (int) post($k)));
        Db::exec(
            'INSERT INTO attendance_days (employee_id, work_date, shift_id, status, first_in, last_out, punch_count, scheduled_minutes, worked_minutes, late_minutes, early_minutes, overtime_minutes, anomalies, manual, note, updated_at)
             VALUES (?, ?, (SELECT shift_id FROM employees WHERE id = ?), ?, NULL, NULL, 0, 0, ?, ?, ?, ?, NULL, 1, ?, ?)
             ON DUPLICATE KEY UPDATE status = VALUES(status), worked_minutes = VALUES(worked_minutes), late_minutes = VALUES(late_minutes), early_minutes = VALUES(early_minutes),
               overtime_minutes = VALUES(overtime_minutes), manual = 1, note = VALUES(note), updated_at = VALUES(updated_at)',
            [$emp, $date, $emp, $status, $m('worked'), $m('late'), $m('early'), $m('overtime'), $note, date('Y-m-d H:i:s')]
        );
        Audit::log('attendance.edit', 'employee', $emp, ['date' => $date, 'status' => $status, 'note' => $note]);
        flash('ok', t('attendance.edited'));
        redirect('attendance?date=' . $date);
    }

    public static function recalc(): void
    {
        $from = self::date(post('from'), date('Y-m-d', strtotime('-30 days')));
        $to = self::date(post('to'), date('Y-m-d'));
        if ($to < $from || strtotime($to) - strtotime($from) > 93 * 86400) {
            flash('err', t('attendance.err_range'));
            redirect('attendance');
        }
        $force = Auth::is('admin') && post('force') === '1';
        $n = AttendanceService::recalcAll($from, $to, $force);
        Audit::log('attendance.recalc', null, null, ['from' => $from, 'to' => $to, 'force' => $force]);
        flash('ok', t('attendance.recalculated', ['n' => $n]));
        redirect('attendance?date=' . $to);
    }

    public static function punches(): void
    {
        $from = self::date(qs('from'), date('Y-m-d'));
        $to = self::date(qs('to'), $from);
        $emp = (int) qs('emp');
        $src = qs('src');
        $where = ['p.punched_at BETWEEN ? AND ?'];
        $args = [$from . ' 00:00:00', $to . ' 23:59:59'];
        if ($emp > 0) {
            $where[] = 'p.employee_id = ?';
            $args[] = $emp;
        }
        if ($src === 'web') {
            $where[] = 'p.device_id = 0 AND p.method = \'web\'';
        } elseif ($src === 'manual') {
            $where[] = 'p.method IN (\'manual\', \'import\')';
        } elseif ($src === 'unmatched') {
            $where[] = 'p.employee_id IS NULL';
        } elseif (ctype_digit($src) && (int) $src > 0) {
            $where[] = 'p.device_id = ?';
            $args[] = (int) $src;
        }
        $rows = Db::all(
            'SELECT p.*, e.first_name, e.last_name, e.code, d.name AS device
               FROM punches p LEFT JOIN employees e ON e.id = p.employee_id LEFT JOIN devices d ON d.id = p.device_id
              WHERE ' . implode(' AND ', $where) . ' ORDER BY p.punched_at DESC, p.id DESC LIMIT 300',
            $args
        );
        // the number on every source button: same dates and employee, whatever the source chosen
        $cw = ['p.punched_at BETWEEN ? AND ?'];
        $cargs = [$from . ' 00:00:00', $to . ' 23:59:59'];
        if ($emp > 0) {
            $cw[] = 'p.employee_id = ?';
            $cargs[] = $emp;
        }
        $c = Db::one("SELECT COUNT(*) AS n, COALESCE(SUM(p.device_id = 0 AND p.method = 'web'), 0) AS web, COALESCE(SUM(p.method IN ('manual', 'import')), 0) AS manual,
                             COALESCE(SUM(p.employee_id IS NULL), 0) AS unmatched FROM punches p WHERE " . implode(' AND ', $cw), $cargs);
        $counts = ['' => (int) $c['n'], 'web' => (int) $c['web'], 'manual' => (int) $c['manual'], 'unmatched' => (int) $c['unmatched']];
        foreach (Db::all('SELECT p.device_id, COUNT(*) AS n FROM punches p WHERE p.device_id > 0 AND ' . implode(' AND ', $cw) . ' GROUP BY p.device_id', $cargs) as $d) {
            $counts[(string) $d['device_id']] = (int) $d['n'];
        }
        View::render('attendance/punches', [
            'counts' => $counts,
            'title' => t('nav.punches'), 'active' => 'punches', 'rows' => $rows, 'from' => $from, 'to' => $to, 'emp' => $emp, 'src' => $src,
            'employees' => Db::all("SELECT id, code, first_name, last_name FROM employees ORDER BY first_name, last_name"),
            'devices' => Db::all('SELECT id, name FROM devices ORDER BY name'),
            'unmatched' => Db::all('SELECT device_user_id, COUNT(*) AS n, MAX(punched_at) AS last_at FROM punches WHERE employee_id IS NULL GROUP BY device_user_id ORDER BY last_at DESC LIMIT 20'),
        ]);
    }

    public static function addPunch(): void
    {
        $emp = Db::one('SELECT id, code FROM employees WHERE id = ?', [(int) post('employee_id')]);
        $date = self::date(post('date'), '');
        $time = post('time');
        $reason = mb_substr(post('reason'), 0, 200);
        $ts = ($date !== '' && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) ? strtotime("$date $time:00") : false;
        if (!$emp || $ts === false || !PunchService::plausible($ts) || $reason === '') {
            flash('err', t('punches.err_add'));
            redirect('punches');
        }
        $res = PunchService::record($emp['code'], $ts, 0, 'manual', 'unknown', ['reason' => $reason, 'by' => Auth::id()], Auth::id());
        if ($res['inserted']) {
            Audit::log('punch.manual', 'employee', $emp['id'], ['at' => date('Y-m-d H:i', $ts), 'reason' => $reason]);
            flash('ok', t('punches.added'));
        } else {
            flash('err', t('punches.err_duplicate'));
        }
        redirect('punches?from=' . $date . '&to=' . $date);
    }

    public static function deletePunch(): void
    {
        $id = (int) post('id');
        $p = Db::one('SELECT * FROM punches WHERE id = ?', [$id]);
        if ($p) {
            Db::exec('DELETE FROM punches WHERE id = ?', [$id]);
            Audit::log('punch.delete', 'punch', $id, ['code' => $p['device_user_id'], 'at' => $p['punched_at'], 'method' => $p['method']]);
            if ($p['employee_id']) {
                PunchService::recalcAround((int) $p['employee_id'], [strtotime($p['punched_at'])]);
            }
            flash('ok', t('punches.deleted'));
        }
        redirect('punches?from=' . substr((string) ($p['punched_at'] ?? date('Y-m-d')), 0, 10));
    }

    /** The selfie taken at the moment of a web punch (only for signed-in people; the file name is read from the database, never from the request). */
    public static function selfie(): void
    {
        $p = Db::one('SELECT meta FROM punches WHERE id = ?', [(int) qs('id')]);
        $meta = $p && $p['meta'] ? json_decode($p['meta'], true) : null;
        $rel = is_array($meta) ? (string) ($meta['selfie'] ?? '') : '';
        $file = ROOT . '/storage/selfies/' . $rel;
        if (!preg_match('#^\d{4}-\d{2}/[A-Za-z0-9._-]+\.jpg$#', $rel) || !is_file($file)) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: image/jpeg');
        header('Cache-Control: private, max-age=3600');
        header('Content-Length: ' . filesize($file));
        readfile($file);
        exit;
    }
}
