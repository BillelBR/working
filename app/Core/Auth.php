<?php
declare(strict_types=1);

namespace App\Core;

/** Sessions and sign-in for the people who run the platform (admin and HR). Employees punch on the clock page, they do not sign in. */
final class Auth
{
    private const IDLE_SECONDS = 8 * 3600;
    private const MAX_FAILS = 8;               // tries per account in the window
    private const MAX_FAILS_IP = 20;            // tries per address in the window
    private const WINDOW_MINUTES = 15;

    private static ?array $user = null;
    private static bool $loaded = false;

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_name('wk_sid');
            ini_set('session.use_strict_mode', '1');
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => base_path() === '' ? '/' : base_path(),
                'httponly' => true,
                'samesite' => 'Lax',
                'secure' => is_https(),
            ]);
            session_start();
        }
        if (isset($_SESSION['uid'], $_SESSION['seen']) && time() - (int) $_SESSION['seen'] > self::IDLE_SECONDS) {
            self::logout();
            session_start();
        }
        if (isset($_SESSION['uid'])) {
            $_SESSION['seen'] = time();
        }
    }

    public static function user(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            if (!empty($_SESSION['uid'])) {
                self::$user = Db::one('SELECT id, username, full_name, role, lang FROM users WHERE id = ? AND active = 1', [$_SESSION['uid']]);
                if (self::$user === null) {
                    unset($_SESSION['uid']);
                }
            }
        }
        return self::$user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): ?int
    {
        $u = self::user();
        return $u ? (int) $u['id'] : null;
    }

    public static function is(string ...$roles): bool
    {
        $u = self::user();
        return $u !== null && in_array($u['role'], $roles, true);
    }

    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    /** @return array{ok:bool, error:string} error is a language key */
    public static function attempt(string $username, string $password, string $ip): array
    {
        $key = 'staff:' . mb_strtolower(mb_substr($username, 0, 50));
        if (!Throttle::enter($key, $ip, 'staff:', self::MAX_FAILS, self::MAX_FAILS_IP, self::WINDOW_MINUTES)) {
            return ['ok' => false, 'error' => 'auth.locked'];
        }
        $row = Db::one('SELECT id, password_hash FROM users WHERE username = ? AND active = 1', [$username]);
        // always run a hash check so an unknown name takes as long as a wrong password
        static $dummy = null;
        $dummy ??= password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
        $hash = $row['password_hash'] ?? $dummy;
        $ok = password_verify($password, $hash) && $row !== null;
        if (!$ok) {
            Throttle::purge();
            return ['ok' => false, 'error' => 'auth.wrong'];
        }
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            Db::exec('UPDATE users SET password_hash = ? WHERE id = ?', [self::hash($password), $row['id']]);
        }
        Throttle::clear($key);                                       // only this account's tries: the address keeps its own count
        Db::exec('UPDATE users SET last_login = ? WHERE id = ?', [date('Y-m-d H:i:s'), $row['id']]);
        session_regenerate_id(true);
        $_SESSION['uid'] = (int) $row['id'];
        $_SESSION['seen'] = time();
        self::$loaded = false;
        return ['ok' => true, 'error' => ''];
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        self::$user = null;
        self::$loaded = false;
    }
}
