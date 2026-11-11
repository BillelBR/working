<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Db;
use App\Core\I18n;
use App\Core\Settings;
use App\Core\View;

final class AuthController
{
    /** Only a path inside this site is accepted as a place to go back to (no "//host", no backslash, no scheme). */
    public static function safePath(string $p): string
    {
        return (preg_match('#^/(?!/)[A-Za-z0-9_\-/.?=&%]*$#', $p) === 1) ? $p : '/';
    }

    public static function loginForm(): void
    {
        if (Auth::check()) {
            redirect(Auth::is('guard') ? 'gate' : '');
        }
        View::render('auth/login', ['title' => t('auth.title'), 'next' => self::safePath(qs('next', '/')), 'error' => ''], 'layout_plain');
    }

    public static function login(): void
    {
        $res = Auth::attempt(post('username'), (string) ($_POST['password'] ?? ''), client_ip());
        if (!$res['ok']) {
            http_response_code($res['error'] === 'auth.locked' ? 429 : 401);
            View::render('auth/login', ['title' => t('auth.title'), 'next' => self::safePath(post('next', '/')), 'error' => t($res['error'])], 'layout_plain');
            return;
        }
        Audit::log('auth.login', 'user', Auth::id());
        redirect(Auth::is('guard') ? 'gate' : self::safePath(post('next', '/')));
    }

    public static function logout(): void
    {
        Audit::log('auth.logout', 'user', Auth::id());
        Auth::logout();
        session_start();
        redirect('login');
    }

    public static function lang(): void
    {
        $l = qs('l');
        if (isset(I18n::LANGS[$l])) {
            setcookie('wk_lang', $l, ['expires' => time() + 365 * 86400, 'path' => base_path() === '' ? '/' : base_path(), 'samesite' => 'Lax', 'secure' => is_https()]);
            if (\App\Core\Config::installed() && Auth::check()) {
                Db::exec('UPDATE users SET lang = ? WHERE id = ?', [$l, Auth::id()]);
            }
        }
        redirect(self::safePath(qs('back', '/')));
    }
}
