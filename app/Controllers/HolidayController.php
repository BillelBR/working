<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Db;
use App\Core\View;
use App\Services\AttendanceService;

final class HolidayController
{
    public static function index(): void
    {
        $year = max(2000, min(2100, (int) qs('year', date('Y'))));
        View::render('holidays/index', [
            'title' => t('nav.holidays'), 'active' => 'holidays', 'year' => $year,
            'rows' => Db::all('SELECT * FROM holidays WHERE holiday_date BETWEEN ? AND ? ORDER BY holiday_date', [$year . '-01-01', $year . '-12-31']),
        ]);
    }

    private static function recalcFrom(string $date): void
    {
        $from = max($date, date('Y-m-d', strtotime('-60 days')));
        if ($from <= date('Y-m-d')) {
            AttendanceService::recalcAll($from, min(date('Y-m-d'), date('Y-m-d', strtotime($date . ' +0 days'))));
        }
    }

    public static function save(): void
    {
        if (post('action') === 'seed') {
            $year = max(2000, min(2100, (int) post('year', date('Y'))));
            foreach (['01-01' => 'holiday.new_year', '01-12' => 'holiday.yennayer', '05-01' => 'holiday.labour', '07-05' => 'holiday.independence', '11-01' => 'holiday.revolution'] as $md => $key) {
                Db::exec('INSERT IGNORE INTO holidays (holiday_date, name) VALUES (?, ?)', [$year . '-' . $md, t($key)]);
            }
            Audit::log('holiday.seed', null, null, ['year' => $year]);
            flash('ok', t('holidays.saved'));
            redirect('holidays?year=' . $year);
        }
        $date = post('holiday_date');
        $name = mb_substr(post('name'), 0, 120);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $name === '') {
            flash('err', t('holidays.err'));
            redirect('holidays');
        }
        // a holiday can last several days: the optional end date adds one row per day
        $end = post('end_date');
        $last = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $end) && $end >= $date && strtotime($end) - strtotime($date) <= 30 * 86400) ? $end : $date;
        for ($d = strtotime($date); $d <= strtotime($last); $d = strtotime('+1 day', $d)) {
            Db::exec('INSERT INTO holidays (holiday_date, name) VALUES (?, ?) ON DUPLICATE KEY UPDATE name = VALUES(name)', [date('Y-m-d', $d), $name]);
        }
        if ($date <= date('Y-m-d')) {
            AttendanceService::recalcAll(max($date, date('Y-m-d', strtotime('-60 days'))), min($last, date('Y-m-d')));
        }
        Audit::log('holiday.save', null, null, ['from' => $date, 'to' => $last, 'name' => $name]);
        flash('ok', t('holidays.saved'));
        redirect('holidays?year=' . substr($date, 0, 4));
    }

    public static function delete(): void
    {
        $id = (int) post('id');
        $h = Db::one('SELECT * FROM holidays WHERE id = ?', [$id]);
        if ($h) {
            Db::exec('DELETE FROM holidays WHERE id = ?', [$id]);
            if ($h['holiday_date'] <= date('Y-m-d')) {
                AttendanceService::recalcAll(max($h['holiday_date'], date('Y-m-d', strtotime('-60 days'))), $h['holiday_date']);
            }
            Audit::log('holiday.delete', null, $id, ['date' => $h['holiday_date']]);
            flash('ok', t('holidays.deleted'));
        }
        redirect('holidays?year=' . substr((string) ($h['holiday_date'] ?? date('Y')), 0, 4));
    }
}
