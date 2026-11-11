<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Db;
use App\Core\View;
use App\Core\I18n;
use App\Services\AttendanceService;
use App\Services\XlsxWriter;

final class ReportController
{
    private static function month(): string
    {
        $m = qs('month');
        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m) ? $m : date('Y-m');
    }

    /** One line per employee: the days of the month as codes, and the totals. */
    public static function build(string $month, int $dep = 0): array
    {
        $first = $month . '-01';
        $last = min(date('Y-m-t', strtotime($first)), date('Y-m-d'));
        if ($first > date('Y-m-d')) {
            return ['days' => [], 'rows' => [], 'first' => $first, 'last' => $last];
        }
        $missing = (int) Db::val(
            "SELECT COUNT(*) FROM employees e WHERE (e.hire_date IS NULL OR e.hire_date <= ?) AND (e.end_date IS NULL OR e.end_date >= ?)
               AND (SELECT COUNT(*) FROM attendance_days a WHERE a.employee_id = e.id AND a.work_date BETWEEN GREATEST(?, COALESCE(e.hire_date, ?)) AND LEAST(?, COALESCE(e.end_date, ?))) = 0",
            [$last, $first, $first, $first, $last, $last]
        );
        if ($missing > 0) {
            AttendanceService::recalcAll($first, $last);
        }
        $emps = Db::all(
            "SELECT e.id, e.code, e.first_name, e.last_name, d.name AS dept FROM employees e LEFT JOIN departments d ON d.id = e.department_id
              WHERE (e.hire_date IS NULL OR e.hire_date <= ?) AND (e.end_date IS NULL OR e.end_date >= ?)" . ($dep > 0 ? ' AND e.department_id = ' . (int) $dep : '') . ' ORDER BY e.first_name, e.last_name',
            [$last, $first]
        );
        $byEmp = [];
        foreach (Db::all('SELECT * FROM attendance_days WHERE work_date BETWEEN ? AND ?', [$first, $last]) as $a) {
            $byEmp[(int) $a['employee_id']][(int) substr($a['work_date'], 8, 2)] = $a;
        }
        $days = [];
        for ($d = strtotime($first); $d <= strtotime($last); $d = strtotime('+1 day', $d)) {
            $days[] = ['n' => (int) date('j', $d), 'w' => (int) date('w', $d)];
        }
        $rows = [];
        foreach ($emps as $e) {
            $t = ['present' => 0, 'absent' => 0, 'leave' => 0, 'late_days' => 0, 'late_min' => 0, 'early_min' => 0, 'overtime' => 0, 'worked' => 0, 'incomplete' => 0];
            $cells = [];
            foreach ($days as $d) {
                $a = $byEmp[(int) $e['id']][$d['n']] ?? null;
                $code = '';
                if ($a) {
                    switch ($a['status']) {
                        case 'present': $t['present']++; $code = (int) $a['late_minutes'] > 0 ? 'L' : 'P'; break;
                        case 'absent': $t['absent']++; $code = 'A'; break;
                        case 'leave': $t['leave']++; $code = 'V'; break;
                        case 'holiday': $code = 'H'; break;
                        case 'incomplete': $t['incomplete']++; $code = 'I'; break;
                        case 'pending': $code = $a['first_in'] ? 'P' : ''; break;
                        default: $code = '-';
                    }
                    if ((int) $a['late_minutes'] > 0) {
                        $t['late_days']++;
                    }
                    $t['late_min'] += (int) $a['late_minutes'];
                    $t['early_min'] += (int) $a['early_minutes'];
                    $t['overtime'] += (int) $a['overtime_minutes'];
                    $t['worked'] += (int) $a['worked_minutes'];
                }
                $cells[] = $code;
            }
            $rows[] = ['emp' => $e, 'cells' => $cells, 't' => $t];
        }
        return ['days' => $days, 'rows' => $rows, 'first' => $first, 'last' => $last];
    }

    public static function monthly(): void
    {
        $month = self::month();
        $dep = (int) qs('dep');
        View::render('reports/monthly', [
            'title' => t('nav.reports'), 'active' => 'reports', 'month' => $month, 'dep' => $dep, 'data' => self::build($month, $dep),
            'departments' => Db::all('SELECT * FROM departments ORDER BY name'),
            'prev' => date('Y-m', strtotime($month . '-01 -1 month')), 'next' => date('Y-m', strtotime($month . '-01 +1 month')),
        ]);
    }

    /** CSV for Excel: UTF-8 with a byte order mark and semicolons (what Excel expects in French and Arabic settings). */
    public static function export(): void
    {
        $month = self::month();
        $data = self::build($month, (int) qs('dep'));
        Audit::log('report.export', null, null, ['month' => $month, 'format' => qs('fmt') === 'csv' ? 'csv' : 'xlsx']);
        if (qs('fmt') !== 'csv') {                                     // the real Excel file: codes as text, totals as numbers
            $head = array_merge([t('employees.code'), t('employees.name'), t('employees.department')], array_map(static fn (array $d): string => (string) $d['n'], $data['days']),
                [t('reports.present'), t('reports.absent'), t('reports.leave'), t('reports.late_days'), t('reports.late_min'), t('reports.early_min'), t('reports.overtime_min'), t('reports.worked_min')]);
            $rows = [];
            foreach ($data['rows'] as $r) {
                $line = [$r['emp']['code'], trim($r['emp']['first_name'] . ' ' . $r['emp']['last_name']), (string) $r['emp']['dept']];
                foreach ($r['cells'] as $c) {
                    $line[] = $c;
                }
                foreach (['present', 'absent', 'leave', 'late_days', 'late_min', 'early_min', 'overtime', 'worked'] as $k) {
                    $line[] = ['t' => 'n', 'v' => (string) $r['t'][$k]];
                }
                $rows[] = $line;
            }
            $body = XlsxWriter::build(t('nav.reports') . ' ' . $month, $head, $rows, I18n::dir() === 'rtl');
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="attendance-' . $month . '.xlsx"');
            header('Content-Length: ' . strlen($body));
            echo $body;
            exit;
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="attendance-' . $month . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        $csv = static function (array $f) use ($out): void {
            $f = array_map(static fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v, $f);   // a cell must never start a formula
            fputcsv($out, $f, ';', '"', '');
        };
        $csv(array_merge([t('employees.code'), t('employees.name'), t('employees.department')], array_map(static fn (array $d): string => (string) $d['n'], $data['days']),
            [t('reports.present'), t('reports.absent'), t('reports.leave'), t('reports.late_days'), t('reports.late_min'), t('reports.early_min'), t('reports.overtime_min'), t('reports.worked_min')]));
        foreach ($data['rows'] as $r) {
            $csv(array_merge([$r['emp']['code'], trim($r['emp']['first_name'] . ' ' . $r['emp']['last_name']), (string) $r['emp']['dept']], $r['cells'],
                [$r['t']['present'], $r['t']['absent'], $r['t']['leave'], $r['t']['late_days'], $r['t']['late_min'], $r['t']['early_min'], $r['t']['overtime'], $r['t']['worked']]));
        }
        fclose($out);
        exit;
    }
}
