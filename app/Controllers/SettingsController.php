<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Db;
use App\Core\I18n;
use App\Core\Settings;
use App\Core\View;

final class SettingsController
{
    public static function index(): void
    {
        View::render('settings/index', ['title' => t('nav.settings'), 'active' => 'settings', 's' => Settings::all() + Settings::DEFAULTS, 'zones' => \DateTimeZone::listIdentifiers()]);
    }

    /** A logo for the badges: png, jpg or webp (never svg: it can carry scripts), at most 400 KB. Returns the new file name, '' to remove, null to keep. */
    private static function saveLogo(array &$errors): ?string
    {
        $old = (string) Settings::get('company_logo');
        $drop = static function () use ($old): void {
            if ($old !== '' && preg_match('/^logo-[0-9a-f]{8}\.(png|jpg|webp)$/', $old)) {
                @unlink(ROOT . '/storage/logo/' . $old);
            }
        };
        if (post('remove_logo') === '1') {
            $drop();
            return '';
        }
        $f = $_FILES['company_logo'] ?? null;
        if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        $info = $f['error'] === UPLOAD_ERR_OK && $f['size'] > 0 && $f['size'] <= 400000 ? @getimagesize($f['tmp_name']) : false;
        $ext = $info ? [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'][$info[2]] ?? null : null;
        if (!$info || $ext === null || $info[0] > 2500 || $info[1] > 2500 || !is_uploaded_file($f['tmp_name'])) {
            $errors[] = t('settings.err_logo');
            return null;
        }
        $dir = ROOT . '/storage/logo';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $name = 'logo-' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) {
            $errors[] = t('settings.err_logo');
            return null;
        }
        $drop();
        return $name;
    }

    public static function logo(): void
    {
        $name = (string) Settings::get('company_logo');
        $file = ROOT . '/storage/logo/' . $name;
        if (!preg_match('/^logo-[0-9a-f]{8}\.(png|jpg|webp)$/', $name, $m) || !is_file($file)) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: ' . ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][$m[1]]);
        header('Cache-Control: public, max-age=86400');
        header('Content-Length: ' . filesize($file));
        readfile($file);
        exit;
    }

    public static function save(): void
    {
        $errors = [];
        $set = [];
        $company = mb_substr(post('company_name'), 0, 120);
        if ($company === '') {
            $errors[] = t('settings.err_company');
        }
        $set['company_name'] = $company;
        $set['default_lang'] = isset(I18n::LANGS[post('default_lang')]) ? post('default_lang') : 'ar';
        $set['timezone'] = in_array(post('timezone'), \DateTimeZone::listIdentifiers(), true) ? post('timezone') : 'Africa/Algiers';
        $set['currency'] = mb_substr(post('currency', 'DZD'), 0, 8) ?: 'DZD';
        $set['pay_day'] = (string) max(0, min(31, (int) post('pay_day')));
        $ps = post('payroll_start');
        $set['payroll_start'] = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ps) ? $ps : (string) Settings::get('payroll_start');
        $set['dedupe_minutes'] = (string) max(0, min(60, (int) post('dedupe_minutes')));
        $set['window_before'] = (string) max(0, min(720, (int) post('window_before')));
        $set['window_after'] = (string) max(0, min(1080, (int) post('window_after')));
        foreach (['clock_enabled', 'clock_require_qr', 'clock_require_selfie', 'clock_geo_enabled', 'auto_approve_devices', 'gate_enabled', 'gate_qr', 'gate_face', 'gate_hand', 'gate_speak', 'gate_photo'] as $k) {
            $set[$k] = post($k) === '1' ? '1' : '0';
        }
        foreach (['clock_lat' => 90, 'clock_lng' => 180] as $k => $max) {
            $v = str_replace(',', '.', post($k));
            if ($v !== '' && (!is_numeric($v) || abs((float) $v) > $max)) {
                $errors[] = t('settings.err_gps');
                $v = '';
            }
            $set[$k] = $v;
        }
        $fd = str_replace(',', '.', post('gate_face_distance', '0.50'));
        $set['gate_face_distance'] = is_numeric($fd) ? (string) max(0.30, min(0.60, (float) $fd)) : '0.50';
        $cc = preg_replace('/\D+/', '', post('phone_country', '213')) ?? '';
        $set['phone_country'] = $cc !== '' && strlen($cc) <= 4 ? $cc : '213';
        $set['badge_color'] = preg_match('/^#[0-9a-fA-F]{6}$/', post('badge_color')) ? strtolower(post('badge_color')) : '#5b45f0';
        $set['badge_note'] = mb_substr(post('badge_note'), 0, 160);
        $logo = self::saveLogo($errors);
        if ($logo !== null) {
            $set['company_logo'] = $logo;
        }
        $set['gate_liveness'] = (string) max(0, min(2, (int) post('gate_liveness', '1')));
        $set['clock_radius'] = (string) max(20, min(5000, (int) post('clock_radius', '150')));
        if ($set['clock_geo_enabled'] === '1' && ($set['clock_lat'] === '' || $set['clock_lng'] === '')) {
            $errors[] = t('settings.err_gps_needed');
            $set['clock_geo_enabled'] = '0';
        }
        $set['clock_allowed_nets'] = self::cleanNets(post('clock_allowed_nets'), $errors);
        $set['portal_allowed_nets'] = self::cleanNets(post('portal_allowed_nets'), $errors);
        $set['portal_enabled'] = post('portal_enabled') === '1' ? '1' : '0';
        $set['annual_leave_days'] = (string) max(0, min(366, (int) post('annual_leave_days', '30')));
        $url = rtrim(post('public_url'), '/');
        if ($url !== '' && !preg_match('#^https?://[A-Za-z0-9.\-:\[\]]+(/[A-Za-z0-9_\-/]*)?$#', $url)) {
            $errors[] = t('settings.err_url');
            $url = '';
        }
        $set['public_url'] = $url;

        foreach ($set as $k => $v) {
            Settings::set($k, $v);
        }
        Audit::log('settings.save');
        foreach ($errors as $e) {
            flash('err', $e);
        }
        if (!$errors) {
            flash('ok', t('settings.saved'));
        }
        redirect('settings');
    }

    /** One network per line (192.168.1.0/24 or one address); bad ones are reported and dropped. */
    private static function cleanNets(string $raw, array &$errors): string
    {
        $nets = [];
        foreach (preg_split('/[\s,;]+/', $raw) ?: [] as $n) {
            if ($n === '') {
                continue;
            }
            [$addr, $bits] = array_pad(explode('/', $n, 2), 2, null);
            if (filter_var($addr, FILTER_VALIDATE_IP) && ($bits === null || (ctype_digit($bits) && (int) $bits <= (str_contains($addr, ':') ? 128 : 32)))) {
                $nets[] = $n;
            } else {
                $errors[] = t('settings.err_net', ['net' => $n]);
            }
        }
        return implode("\n", $nets);
    }

    public static function users(): void
    {
        View::render('settings/users', ['title' => t('nav.users'), 'active' => 'users', 'users' => Db::all('SELECT id, username, full_name, role, active, last_login FROM users ORDER BY active DESC, username')]);
    }

    public static function saveUser(): void
    {
        $id = (int) post('id');
        $username = post('username');
        $full = mb_substr(post('full_name'), 0, 120);
        $role = in_array(post('role'), ['admin', 'guard'], true) ? post('role') : 'hr';
        $active = post('active', '1') === '0' ? 0 : 1;
        $pass = (string) ($_POST['password'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_.@-]{3,60}$/', $username) || $full === '' || (!$id && mb_strlen($pass) < 8) || ($pass !== '' && mb_strlen($pass) < 8)) {
            flash('err', t('users.err'));
            redirect('users');
        }
        if ((int) Db::val('SELECT COUNT(*) FROM users WHERE username = ? AND id <> ?', [$username, $id]) > 0) {
            flash('err', t('users.err_taken'));
            redirect('users');
        }
        if ($id) {
            $admins = (int) Db::val("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1 AND id <> ?", [$id]);
            if (($role !== 'admin' || !$active) && $admins === 0) {
                flash('err', t('users.err_last_admin'));
                redirect('users');
            }
            Db::exec('UPDATE users SET username = ?, full_name = ?, role = ?, active = ? WHERE id = ?', [$username, $full, $role, $active, $id]);
            if ($pass !== '') {
                Db::exec('UPDATE users SET password_hash = ? WHERE id = ?', [Auth::hash($pass), $id]);
            }
            Audit::log('user.update', 'user', $id, ['role' => $role, 'active' => $active, 'password_changed' => $pass !== '']);
        } else {
            $id = Db::insert('INSERT INTO users (username, full_name, password_hash, role, lang, active, created_at) VALUES (?, ?, ?, ?, NULL, 1, ?)', [$username, $full, Auth::hash($pass), $role, date('Y-m-d H:i:s')]);
            Audit::log('user.create', 'user', $id, ['role' => $role]);
        }
        flash('ok', t('users.saved'));
        redirect('users');
    }

    public static function account(): void
    {
        View::render('settings/account', ['title' => t('nav.account'), 'active' => 'account', 'me' => Db::one('SELECT id, username, full_name, role, lang FROM users WHERE id = ?', [Auth::id()])]);
    }

    public static function saveAccount(): void
    {
        $full = mb_substr(post('full_name'), 0, 120);
        $new = (string) ($_POST['new_password'] ?? '');
        if ($full === '') {
            flash('err', t('users.err'));
            redirect('account');
        }
        if ($new !== '') {
            $hash = (string) Db::val('SELECT password_hash FROM users WHERE id = ?', [Auth::id()]);
            if (!password_verify((string) ($_POST['current_password'] ?? ''), $hash)) {
                flash('err', t('account.err_current'));
                redirect('account');
            }
            if (mb_strlen($new) < 8) {
                flash('err', t('install.err_password'));
                redirect('account');
            }
            Db::exec('UPDATE users SET password_hash = ? WHERE id = ?', [Auth::hash($new), Auth::id()]);
            Audit::log('user.password', 'user', Auth::id());
        }
        Db::exec('UPDATE users SET full_name = ? WHERE id = ?', [$full, Auth::id()]);
        flash('ok', t('settings.saved'));
        redirect('account');
    }
}
