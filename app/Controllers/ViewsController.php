<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Db;

/**
 * Filters a person keeps on a list ("late in the workshop", "unmatched punches"): the list's query string stored under a name, one set per person.
 * Applying one is a plain link to the list with that query, so nothing here can send a person anywhere but to one of the lists below.
 */
final class ViewsController
{
    /** page key => path of the list. The only places a saved filter can lead to. */
    public const PAGES = ['attendance' => 'attendance', 'employees' => 'employees', 'punches' => 'punches', 'payroll' => 'payroll', 'gatelog' => 'gate/log'];
    /** Parameters that are about the moment, not about the filter: left out unless the person asks to keep them. */
    public const DATES = ['date', 'from', 'to', 'period', 'month'];
    private const MAX_PER_PAGE = 20;

    /** Cleans a query string: only simple name=value pairs with short names and values, rebuilt from scratch. */
    public static function clean(string $raw, bool $keepDates): string
    {
        parse_str($raw, $in);
        $out = [];
        foreach ($in as $k => $v) {
            $k = (string) $k;
            if (!is_string($v) || !preg_match('/^[a-z_]{1,20}$/', $k) || $v === '' || mb_strlen($v) > 60 || $k === '_csrf' || (!$keepDates && in_array($k, self::DATES, true))) {
                continue;
            }
            $out[$k] = $v;
        }
        ksort($out);
        return http_build_query($out);
    }

    /** What the list's partial needs: the saved filters of this person for this page, and the current filters (cleaned). */
    public static function forPage(string $page): array
    {
        $rows = Db::all('SELECT id, name, query FROM saved_views WHERE user_id = ? AND page = ? ORDER BY name', [Auth::id(), $page]);
        $now = self::clean((string) ($_SERVER['QUERY_STRING'] ?? ''), false);
        foreach ($rows as &$r) {
            $r['on'] = self::clean($r['query'], false) === $now;
        }
        return ['views' => $rows, 'now' => $now, 'path' => self::PAGES[$page] ?? ''];
    }

    public static function save(): void
    {
        $page = post('page');
        $name = mb_substr(post('name'), 0, 60);
        $query = self::clean(post('query'), post('keep_dates') === '1');
        if (!isset(self::PAGES[$page]) || $name === '') {
            flash('err', t('views.err_name'));
            redirect(self::PAGES[$page] ?? '');
        }
        $back = self::PAGES[$page] . ($query !== '' ? '?' . $query : '');
        if ((int) Db::val('SELECT COUNT(*) FROM saved_views WHERE user_id = ? AND page = ?', [Auth::id(), $page]) >= self::MAX_PER_PAGE
            && !Db::val('SELECT 1 FROM saved_views WHERE user_id = ? AND page = ? AND name = ?', [Auth::id(), $page, $name])) {
            flash('err', t('views.err_many', ['n' => self::MAX_PER_PAGE]));
            redirect($back);
        }
        Db::exec(
            'INSERT INTO saved_views (user_id, page, name, query, created_at) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE query = VALUES(query)',
            [Auth::id(), $page, $name, $query, date('Y-m-d H:i:s')]
        );
        flash('ok', t('views.saved', ['name' => $name]));
        redirect($back);
    }

    public static function delete(): void
    {
        $row = Db::one('SELECT id, page, name FROM saved_views WHERE id = ? AND user_id = ?', [(int) post('id'), Auth::id()]);
        if ($row) {
            Db::exec('DELETE FROM saved_views WHERE id = ?', [$row['id']]);
            flash('ok', t('views.deleted', ['name' => $row['name']]));
        }
        redirect(self::PAGES[$row['page'] ?? ''] ?? '');
    }
}
