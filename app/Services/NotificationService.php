<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use App\Core\Settings;

/**
 * Things the managers should know about, found by looking at the data: a leave waiting for an answer, an unknown number punching, a terminal that
 * went quiet, a suspension that has ended, salaries overdue, doubtful tries at the entrance camera. A sweep runs at most once a minute, when a
 * page asks for the bell's number, and every finding is told once (the `dedupe` key), so nothing piles up. No text is stored, only the kind and
 * its numbers: each person reads it in their own language.
 */
final class NotificationService
{
    public const KINDS = ['leave_request', 'unmatched', 'device_pending', 'device_offline', 'suspension_end', 'payroll_due', 'gate_alert'];
    private const KEEP_DAYS = 60;
    private const EVERY = 60;               // seconds between two sweeps
    private const QUIET_MIN = 30;           // a terminal silent for that long, in work hours, is reported

    private static function add(string $kind, string $level, string $dedupe, array $params, string $link): void
    {
        Db::exec(
            'INSERT IGNORE INTO notifications (kind, level, dedupe, params, link, created_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$kind, $level, mb_substr($dedupe, 0, 80), json_encode($params, JSON_UNESCAPED_UNICODE), $link, date('Y-m-d H:i:s')]
        );
    }

    public static function sweep(bool $force = false): void
    {
        $now = time();
        if (!$force && $now - Settings::int('notif_sweep_at', 0) < self::EVERY) {
            return;
        }
        Settings::set('notif_sweep_at', (string) $now);
        $today = date('Y-m-d');

        foreach (Db::all("SELECT l.id, l.type, l.start_date, l.end_date, e.first_name, e.last_name FROM leaves l JOIN employees e ON e.id = l.employee_id WHERE l.status = 'pending' ORDER BY l.id LIMIT 50") as $l) {
            self::add('leave_request', 'warn', 'leave:' . $l['id'], ['name' => trim($l['first_name'] . ' ' . $l['last_name']), 'from' => $l['start_date'], 'to' => $l['end_date']], 'leaves');
        }
        // numbers nobody owns yet: one message for the whole set (and a new one when a new number appears), not one per number
        $ids = array_map('strval', array_column(Db::all('SELECT DISTINCT device_user_id FROM punches WHERE employee_id IS NULL AND punched_at >= ? ORDER BY device_user_id LIMIT 200', [date('Y-m-d', strtotime('-30 days')) . ' 00:00:00']), 'device_user_id'));
        if ($ids) {
            self::add('unmatched', 'warn', 'unmatched:' . substr(md5(implode(',', $ids)), 0, 16), ['n' => count($ids), 'ids' => implode(', ', array_slice($ids, 0, 4)) . (count($ids) > 4 ? '…' : '')], 'punches?src=unmatched&from=' . date('Y-m-d', strtotime('-30 days')) . '&to=' . $today);
        }
        foreach (Db::all('SELECT id, name FROM devices WHERE approved = 0') as $d) {
            self::add('device_pending', 'warn', 'devpending:' . $d['id'], ['name' => (string) $d['name']], 'devices');
        }
        $h = (int) date('G');
        if ($h >= 6 && $h < 22) {                 // a terminal is allowed to be quiet at night
            foreach (Db::all(
                "SELECT id, name, last_seen FROM devices WHERE approved = 1 AND enabled = 1 AND protocol = 'adms' AND last_seen IS NOT NULL AND last_seen < ?",
                [date('Y-m-d H:i:s', $now - self::QUIET_MIN * 60)]
            ) as $d) {
                self::add('device_offline', 'bad', 'devoff:' . $d['id'] . ':' . $today, ['name' => (string) $d['name'], 'since' => $d['last_seen']], 'devices');
            }
        }
        foreach (Db::all(
            "SELECT e.id, e.first_name, e.last_name, s.end_date FROM employees e JOIN employee_suspensions s ON s.employee_id = e.id
              WHERE e.status = 'suspended' AND s.end_date IS NOT NULL AND s.end_date <= ? AND s.id = (SELECT MAX(s2.id) FROM employee_suspensions s2 WHERE s2.employee_id = e.id)",
            [$today]
        ) as $s) {
            self::add('suspension_end', 'info', 'susp:' . $s['id'] . ':' . $s['end_date'], ['name' => trim($s['first_name'] . ' ' . $s['last_name']), 'date' => $s['end_date']], 'employees/view?id=' . $s['id']);
        }
        foreach (Db::all("SELECT period, COUNT(*) AS n FROM payments WHERE status = 'due' AND due_date < ? GROUP BY period", [$today]) as $p) {
            self::add('payroll_due', 'bad', 'payroll:' . $p['period'], ['period' => $p['period'], 'n' => (int) $p['n']], 'payroll?period=' . $p['period'] . '&status=due');
        }
        $bad = (int) Db::val("SELECT COUNT(*) FROM gate_log WHERE at >= ? AND result IN ('unknown', 'notlive')", [date('Y-m-d 00:00:00')]);
        if ($bad >= 5) {                          // the same message is told again only when the day's number has doubled
            $step = 1 << (int) floor(log($bad / 5, 2));
            self::add('gate_alert', 'bad', 'gate:' . $today . ':' . $step, ['n' => $bad], 'gate/log?r=unknown');
        }
        Db::exec('DELETE FROM notifications WHERE created_at < ?', [date('Y-m-d H:i:s', $now - self::KEEP_DAYS * 86400)]);
    }

    public static function unread(int $userId): int
    {
        return (int) Db::val('SELECT COUNT(*) FROM notifications n WHERE n.id > (SELECT notif_seen_id FROM users WHERE id = ?)', [$userId]);
    }

    public static function seenId(int $userId): int
    {
        return (int) Db::val('SELECT notif_seen_id FROM users WHERE id = ?', [$userId]);
    }

    /** Everything up to the newest is read now. */
    public static function markSeen(int $userId): void
    {
        Db::exec('UPDATE users SET notif_seen_id = (SELECT COALESCE(MAX(id), 0) FROM notifications) WHERE id = ?', [$userId]);
    }

    /** @return list<array{id:int, level:string, kind:string, text:string, link:string, at:string}> newest first */
    public static function recent(int $limit = 100, int $afterId = 0): array
    {
        $out = [];
        foreach (Db::all('SELECT * FROM notifications WHERE id > ? ORDER BY id DESC LIMIT ' . (int) $limit, [$afterId]) as $r) {
            $out[] = ['id' => (int) $r['id'], 'level' => (string) $r['level'], 'kind' => (string) $r['kind'], 'text' => self::text($r), 'link' => (string) $r['link'], 'at' => (string) $r['created_at']];
        }
        return $out;
    }

    public static function text(array $r): string
    {
        $p = json_decode((string) $r['params'], true);
        $p = is_array($p) ? $p : [];
        $vars = [];
        foreach ($p as $k => $v) {
            $vars[(string) $k] = (is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}/', $v)) ? (strlen($v) > 10 ? fmt_dt($v) : fmt_date($v)) : (string) $v;
        }
        $key = 'notif.' . $r['kind'];
        return in_array($r['kind'], self::KINDS, true) ? t($key, $vars) : '';
    }
}
