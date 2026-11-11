<?php
declare(strict_types=1);

namespace App\Core;

use App\Services\PunchService;

/**
 * Sign-in of EMPLOYEES to their own portal (/me): the employee number and the PIN already used on the web clock.
 * Separate from Auth (administrators and HR): another session key, a short idle time, its own lock against guessing.
 */
final class EmployeeAuth
{
    private const IDLE_SECONDS = 1800;
    private const MAX_FAILS_PER_CODE = 5;
    private const MAX_FAILS_PER_IP = 20;
    private const WINDOW_MINUTES = 15;

    private static ?array $emp = null;
    private static bool $loaded = false;

    public static function employee(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            if (!empty($_SESSION['emp'])) {
                if (time() - (int) ($_SESSION['emp_seen'] ?? 0) > self::IDLE_SECONDS) {
                    unset($_SESSION['emp'], $_SESSION['emp_seen']);
                } else {
                    self::$emp = Db::one("SELECT id, code, first_name, last_name, position, shift_id, hire_date, status FROM employees WHERE id = ? AND status = 'active'", [$_SESSION['emp']]);
                    if (self::$emp === null) {
                        unset($_SESSION['emp'], $_SESSION['emp_seen']);
                    } else {
                        $_SESSION['emp_seen'] = time();
                    }
                }
            }
        }
        return self::$emp;
    }

    public static function check(): bool
    {
        return self::employee() !== null;
    }

    public static function id(): ?int
    {
        $e = self::employee();
        return $e ? (int) $e['id'] : null;
    }

    /** @return array{ok:bool, error:string} error is a language key */
    public static function attempt(string $code, string $pin, string $ip): array
    {
        $code = mb_substr(trim($code), 0, 30);
        $since = date('Y-m-d H:i:s', time() - self::WINDOW_MINUTES * 60);
        $byIp = (int) Db::val("SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND username LIKE 'portal:%' AND attempted_at >= ?", [$ip, $since]);
        $byCode = (int) Db::val('SELECT COUNT(*) FROM login_attempts WHERE username = ? AND attempted_at >= ?', ['portal:' . $code, $since]);
        if ($byIp >= self::MAX_FAILS_PER_IP || $byCode >= self::MAX_FAILS_PER_CODE) {
            return ['ok' => false, 'error' => 'portal.err_locked'];
        }
        $id = PunchService::findEmployeeId($code);
        $row = $id ? Db::one('SELECT id, pin_hash, status FROM employees WHERE id = ?', [$id]) : null;
        static $dummy = null;
        $dummy ??= password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
        $hash = ($row && $row['pin_hash']) ? $row['pin_hash'] : $dummy;
        $pinOk = password_verify($pin, $hash) && $row !== null && $row['pin_hash'];
        if ($pinOk && $row['status'] !== 'active') {
            return ['ok' => false, 'error' => $row['status'] === 'suspended' ? 'portal.err_suspended' : 'portal.err_left'];
        }
        $ok = $pinOk;
        if (!$ok) {
            Db::exec('INSERT INTO login_attempts (ip, username, attempted_at) VALUES (?, ?, ?)', [$ip, 'portal:' . $code, date('Y-m-d H:i:s')]);
            return ['ok' => false, 'error' => 'portal.err_credentials'];
        }
        Db::exec('DELETE FROM login_attempts WHERE username = ?', ['portal:' . $code]);
        session_regenerate_id(true);
        $_SESSION['emp'] = (int) $row['id'];
        $_SESSION['emp_seen'] = time();
        self::$loaded = false;
        return ['ok' => true, 'error' => ''];
    }

    public static function logout(): void
    {
        unset($_SESSION['emp'], $_SESSION['emp_seen']);
        self::$emp = null;
        self::$loaded = false;
    }
}
