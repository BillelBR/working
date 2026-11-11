<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Db;
use App\Core\I18n;
use App\Core\Settings;
use App\Core\View;
use App\Services\GateService;

/** The entrance page used by the guard, the enrolment of faces and hands, and the printable QR badges. */
final class GateController
{
    /** Speech codes for the browser: it picks an installed voice that matches. */
    private const SPEECH = ['ar' => 'ar-SA', 'fr' => 'fr-FR', 'en' => 'en-US'];

    private static function strings(): array
    {
        $keys = ['disabled', 'refused', 'net', 'wait', 'idle', 'scanning', 'show_hand', 'face_far',
            'loading', 'models_fail', 'cam_denied', 'cam_none', 'cam_busy', 'cam_insecure', 'no_voice', 'start', 'start_hint', 'test_voice', 'voice_test',
            'mode_auto', 'mode_in', 'mode_out', 'camera', 'fullscreen', 'recent', 'nobody', 'qr', 'face', 'hand', 'in', 'out', 'sound', 'session_end',
            'turn_left', 'turn_right', 'look_straight', 'close_hand', 'open_hand', 'live_check', 'live_failed', 'live_ok', 'hold_still'];
        $out = [];
        foreach ($keys as $k) {
            $out[$k] = t('gate.s_' . $k);
        }
        return $out;
    }

    public static function page(): void
    {
        $recent = Db::all(
            'SELECT p.punched_at, p.method, p.direction, e.first_name, e.last_name FROM punches p JOIN employees e ON e.id = p.employee_id
              WHERE p.device_id = ? ORDER BY p.id DESC LIMIT 6',
            [GateService::deviceId()]
        );
        View::render('gate/index', [
            'title' => t('gate.title'), 'company' => Settings::get('company_name'), 'strings' => self::strings(),
            'lang' => I18n::lang(), 'speech' => self::SPEECH[I18n::lang()] ?? 'en-US', 'recent' => $recent,
            'cfg' => [
                'qr' => GateService::enabled('qr'), 'face' => GateService::enabled('face'), 'hand' => GateService::enabled('hand'),
                'speak' => Settings::bool('gate_speak'), 'liveness' => GateService::livenessLevel(), 'photo' => Settings::bool('gate_photo'), 'enabled' => Settings::bool('gate_enabled'),
            ],
            'canManage' => Auth::is('admin', 'hr'), 'isGuard' => Auth::is('guard'),
        ], 'layout_gate');
    }

    public static function punch(): void
    {
        $method = post('method');
        $in = ['code' => (string) ($_POST['code'] ?? ''), 'side' => post('side')];
        $vec = json_decode((string) ($_POST['vec'] ?? ''), true);
        $in['vec'] = is_array($vec) ? $vec : null;
        if (post('fail') === 'notlive') {
            $res = GateService::failLiveness($method, (string) ($_POST['photo'] ?? ''), Auth::id());
        } else {
            $res = GateService::process($method, $in, post('mode', 'auto'), (string) ($_POST['photo'] ?? ''), Auth::id(), post('live') === '1');
        }
        unset($res['score'], $res['reason']);              // the distance helps whoever tries to forge a face, and the HR note is private
        $vars = ['name' => $res['name'] ?? '', 'first' => $res['first'] ?? '', 'time' => $res['again'] ?? ($res['time'] ?? '')];
        $key = $res['ok'] ? ($res['direction'] === 'in' ? 'ok_in' : 'ok_out') : $res['status'];
        json_out($res + ['message' => t('gate.say_' . $key, $vars), 'sound' => $key, 'blocked' => in_array($res['status'], ['suspended', 'left'], true)], $res['ok'] || in_array($res['status'], ['unknown', 'duplicate', 'inactive', 'suspended', 'left', 'notlive'], true) ? 200 : 422);
    }

    // ---- enrolment ------------------------------------------------------------------------------

    public static function enrollPage(): void
    {
        $id = (int) qs('id');
        $e = Db::one('SELECT id, code, first_name, last_name, status, badge_ver FROM employees WHERE id = ?', [$id]);
        if (!$e) {
            redirect('employees');
        }
        $count = static fn (string $k): int => (int) Db::val('SELECT COUNT(*) FROM biometrics WHERE employee_id = ? AND kind = ?', [$id, $k]);
        View::render('gate/enroll', [
            'title' => t('gate.enroll_title'), 'active' => 'employees', 'e' => $e, 'payload' => GateService::badgePayload($e), 'faces' => $count('face'), 'hands' => $count('hand'),
            'facesLive' => (int) Db::val("SELECT COALESCE(MIN(live), 0) FROM biometrics WHERE employee_id = ? AND kind = 'face'", [$id]) === 1,
            'handsLive' => (int) Db::val("SELECT COALESCE(MIN(live), 0) FROM biometrics WHERE employee_id = ? AND kind = 'hand'", [$id]) === 1,
            'handSide' => (string) Db::val("SELECT side FROM biometrics WHERE employee_id = ? AND kind = 'hand' LIMIT 1", [$id]),
            'strings' => self::strings(), 'handOn' => Settings::bool('gate_hand'),
        ]);
    }

    /** After a new employee is created: what is left to do (access message, face with proof of life, hand, badge), one step at a time. */
    public static function welcome(): void
    {
        $id = (int) qs('id');
        $e = Db::one('SELECT id, code, first_name, last_name, position, status, pin_hash, pin_temp, badge_printed_at, phone FROM employees WHERE id = ?', [$id]);
        if (!$e) {
            redirect('employees');
        }
        $bio = static fn (string $k): array => Db::one('SELECT COUNT(*) AS n, COALESCE(MIN(live), 0) AS live FROM biometrics WHERE employee_id = ? AND kind = ?', [$id, $k]) ?? ['n' => 0, 'live' => 0];
        View::render('employees/welcome', [
            'title' => t('welcome.title', ['name' => person_name($e)]), 'active' => 'employees', 'e' => $e, 'face' => $bio('face'), 'hand' => $bio('hand'),
            'handOn' => Settings::bool('gate_hand'), 'faceOn' => Settings::bool('gate_face'), 'qrOn' => Settings::bool('gate_qr'),
            'recentPin' => \App\Services\AccessService::recentPin($id) !== null, 'portal' => Settings::bool('portal_enabled'),
        ]);
    }

    public static function enrollSave(): void
    {
        $id = (int) post('employee_id');
        if (post('consent') !== '1') {
            json_out(['ok' => false, 'message' => t('gate.err_consent')], 422);
        }
        $vectors = json_decode((string) ($_POST['vectors'] ?? ''), true);
        $res = GateService::enroll($id, post('kind'), is_array($vectors) ? $vectors : [], post('side'), Auth::id(), post('live') === '1');
        if (!$res['ok']) {
            json_out(['ok' => false, 'message' => t($res['error'], ['name' => $res['other'] ?? ''])], 422);
        }
        Audit::log('biometric.enroll', 'employee', $id, ['kind' => post('kind'), 'samples' => $res['saved'], 'live' => post('live') === '1']);
        json_out(['ok' => true, 'saved' => $res['saved'], 'message' => t('gate.enrolled', ['n' => $res['saved']])]);
    }

    public static function enrollDelete(): void
    {
        $id = (int) post('employee_id');
        $kind = post('kind');
        if (in_array($kind, ['face', 'hand', 'all'], true) && $id > 0) {
            Db::exec('DELETE FROM biometrics WHERE employee_id = ?' . ($kind === 'all' ? '' : ' AND kind = ?'), $kind === 'all' ? [$id] : [$id, $kind]);
            Audit::log('biometric.delete', 'employee', $id, ['kind' => $kind]);
            flash('ok', t('gate.deleted'));
        }
        redirect('employees/biometrics?id=' . $id);
    }

    // ---- badges ---------------------------------------------------------------------------------

    /** The page where badges are chosen and printed: card (85.6 x 54 mm) or lanyard badge (54 x 86 mm), A4 sheet or one per page. */
    public static function badges(): void
    {
        $fmt = qs('fmt') === 'badge' ? 'badge' : 'card';
        $layout = qs('layout') === 'single' ? 'single' : 'sheet';
        $back = qs('back', '1') !== '0';
        $dep = (int) qs('dep');
        $show = qs('show') === 'new' ? 'new' : 'all';
        $cols = $fmt === 'card' ? 2 : 3;
        $cap = $fmt === 'card' ? 10 : 9;
        $skip = $layout === 'sheet' ? max(0, min($cap - 1, (int) qs('skip'))) : 0;       // slots already used on a partly printed sheet
        $all = Db::all(
            "SELECT e.id, e.code, e.first_name, e.last_name, e.position, e.badge_ver, e.badge_printed_at, e.department_id, d.name AS dept FROM employees e LEFT JOIN departments d ON d.id = e.department_id
              WHERE e.status = 'active'" . ($dep > 0 ? ' AND e.department_id = ' . $dep : '') . ($show === 'new' ? ' AND e.badge_printed_at IS NULL' : '') . ' ORDER BY e.first_name, e.last_name LIMIT 300'
        );
        $picked = null;
        if (isset($_GET['sel']) && is_array($_GET['sel'])) {
            $picked = array_map('intval', $_GET['sel']);
        } elseif (qs('ids') !== '') {
            $picked = array_map('intval', explode(',', qs('ids')));
        }
        $rows = [];
        foreach ($all as $r) {
            if ($picked === null || in_array((int) $r['id'], $picked, true)) {
                $r['payload'] = GateService::badgePayload($r);
                $rows[] = $r;
            }
        }
        // pages: on an A4 sheet the backs are laid out mirrored, so that printing both sides puts every back behind its front
        $slots = array_merge(array_fill(0, $skip, null), $rows);
        $pages = [];
        if ($layout === 'sheet') {
            foreach (array_chunk($slots, $cap) as $chunk) {
                $pages[] = ['kind' => 'front', 'items' => $chunk];
                if ($back) {
                    $mirror = [];
                    foreach (array_chunk($chunk, $cols) as $line) {
                        $line = array_pad($line, $cols, null);
                        $mirror = array_merge($mirror, array_reverse($line));
                    }
                    $pages[] = ['kind' => 'back', 'items' => $mirror];
                }
            }
        } else {
            foreach ($rows as $r) {
                $pages[] = ['kind' => 'front', 'items' => [$r]];
                if ($back) {
                    $pages[] = ['kind' => 'back', 'items' => [$r]];
                }
            }
        }
        // to avoid wasting paper: how many slots stay empty, and the people whose badge was never printed who could fill them
        $sheets = $layout === 'sheet' ? (int) ceil(count($slots) / $cap) : 0;
        $free = $layout === 'sheet' ? $sheets * $cap - count($slots) : 0;
        $fill = [];
        if ($free > 0) {
            $chosen = array_column($rows, 'id');
            $more = Db::all("SELECT id FROM employees WHERE status = 'active' AND badge_printed_at IS NULL" . ($chosen ? ' AND id NOT IN (' . implode(',', array_map('intval', $chosen)) . ')' : '') . ' ORDER BY first_name, last_name LIMIT ' . (int) $free);
            $fill = array_map(static fn (array $m): int => (int) $m['id'], $more);
        }
        $fillUrl = $fill ? url('employees/badges?' . http_build_query(['fmt' => $fmt, 'layout' => $layout, 'back' => $back ? 1 : 0, 'skip' => $skip, 'ids' => implode(',', array_merge($chosen ?? array_column($rows, 'id'), $fill))])) : '';
        View::render('gate/badges', [
            'title' => t('gate.badges_title'), 'active' => 'employees', 'rows' => $rows, 'all' => $all, 'picked' => $picked, 'fmt' => $fmt, 'layout' => $layout, 'back' => $back, 'dep' => $dep,
            'show' => $show, 'skip' => $skip, 'cap' => $cap, 'sheets' => $sheets, 'free' => $free, 'fillCount' => count($fill), 'fillUrl' => $fillUrl,
            'departments' => Db::all('SELECT id, name FROM departments ORDER BY name'), 'pages' => $pages, 'cols' => $cols, 'company' => Settings::get('company_name'),
            'logo' => Settings::get('company_logo') !== '' ? url('logo') . '?v=' . urlencode((string) Settings::get('company_logo')) : '',
            'color' => (string) Settings::get('badge_color'), 'note' => (string) Settings::get('badge_note'),
        ]);
    }

    /** After printing: remembers which badges are on paper, so the next sheet is filled with the people who still need one. */
    public static function badgesPrinted(): void
    {
        $ids = array_filter(array_map('intval', is_array($_POST['sel'] ?? null) ? $_POST['sel'] : []));
        if ($ids) {
            Db::exec('UPDATE employees SET badge_printed_at = ? WHERE id IN (' . implode(',', $ids) . ')', [date('Y-m-d H:i:s')]);
            Audit::log('badge.printed', 'employee', null, ['n' => count($ids)]);
            flash('ok', t('gate.b_marked', ['n' => count($ids)]));
        }
        redirect('employees/badges?' . http_build_query(['show' => 'new']));
    }

    public static function reissue(): void
    {
        $id = (int) post('id');
        if ($id > 0 && Db::exec('UPDATE employees SET badge_ver = badge_ver + 1, badge_printed_at = NULL WHERE id = ?', [$id])) {
            Audit::log('badge.reissue', 'employee', $id);
            flash('ok', t('gate.reissued'));
        }
        redirect('employees/biometrics?id=' . $id);
    }

    // ---- log ------------------------------------------------------------------------------------

    public static function log(): void
    {
        $f = qs('r');
        $rows = Db::all(
            'SELECT g.*, e.first_name, e.last_name FROM gate_log g LEFT JOIN employees e ON e.id = g.employee_id'
            . ($f === 'blocked' ? " WHERE g.result IN ('suspended', 'left')" : (in_array($f, ['ok', 'unknown', 'duplicate', 'inactive', 'suspended', 'left', 'notlive'], true) ? ' WHERE g.result = ' . Db::pdo()->quote($f) : '')) . ' ORDER BY g.id DESC LIMIT 200'
        );
        $counts = ['' => 0, 'ok' => 0, 'unknown' => 0, 'duplicate' => 0, 'blocked' => 0, 'notlive' => 0];
        foreach (Db::all('SELECT result, COUNT(*) AS n FROM gate_log GROUP BY result') as $c) {
            $k = in_array($c['result'], ['suspended', 'left'], true) ? 'blocked' : $c['result'];
            if (isset($counts[$k])) {
                $counts[$k] += (int) $c['n'];
            }
            $counts[''] += (int) $c['n'];
        }
        View::render('gate/log', ['title' => t('gate.log_title'), 'active' => 'gatelog', 'rows' => $rows, 'f' => $f, 'counts' => $counts]);
    }

    public static function photo(): void
    {
        $r = Db::one('SELECT photo FROM gate_log WHERE id = ?', [(int) qs('id')]);
        $rel = (string) ($r['photo'] ?? '');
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
