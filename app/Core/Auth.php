<?php
declare(strict_types=1);

namespace App\Core;

/** Sessions and sign-in for the people who run the platform (admin and HR). Employees punch on the clock page, they do not sign in. */
final class Auth
{
    private const IDLE_SECONDS = 8 * 3600;
    private const MAX_FAILS = 8;
    private const WINDOW_MINUTES = 15;

    private static ?array $user = null;
    private static bool $loaded = false;

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_name('wk_sid');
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
        $since = date('Y-m-d H:i:s', time() - self::WINDOW_MINUTES * 60);
        $fails = (int) Db::val('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at >= ?', [$ip, $since]);
        if ($fails >= self::MAX_FAILS) {
            return ['ok' => false, 'error' => 'auth.locked'];
        }
        $row = Db::one('SELECT id, password_hash FROM users WHERE username = ? AND active = 1', [$username]);
        // always run a hash check so an unknown name takes as long as a wrong password
        static $dummy = null;
        $dummy ??= password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
        $hash = $row['password_hash'] ?? $dummy;
        $ok = password_verify($password, $hash) && $row !== null;
        if (!$ok) {
            Db::exec('INSERT INTO login_attempts (ip, username, attempted_at) VALUES (?, ?, ?)', [$ip, mb_substr($username, 0, 60), date('Y-m-d H:i:s')]);
            Db::exec('DELETE FROM login_attempts WHERE attempted_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
            return ['ok' => false, 'error' => 'auth.wrong'];
        }
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            Db::exec('UPDATE users SET password_hash = ? WHERE id = ?', [self::hash($password), $row['id']]);
        }
        Db::exec('DELETE FROM login_attempts WHERE ip = ?', [$ip]);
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
