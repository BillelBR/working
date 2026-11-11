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
                    self::$emp = Db::one("SELECT id, code, first_name, last_name, position, shift_id, hire_date, status, pin_temp, pin_hash FROM employees WHERE id = ? AND status = 'active'", [$_SESSION['emp']]);
                    if (self::$emp !== null && ($_SESSION['emp_pv'] ?? '') !== substr(hash('sha256', (string) self::$emp['pin_hash']), 0, 16)) {
                        self::$emp = null;                                       // HR reset the PIN or it was changed elsewhere: sign in again
                    }
                    if (self::$emp === null) {
                        unset($_SESSION['emp'], $_SESSION['emp_seen'], $_SESSION['emp_pv']);
                    } else {
                        $_SESSION['emp_seen'] = time();
                    }
                }
            }
        }
        return self::$emp;
    }

    /** The PIN was made by the platform and sent in a message: the employee must choose a PIN of their own before anything else. */
    public static function mustChangePin(): bool
    {
        $e = self::employee();
        return $e !== null && $e['pin_temp'] !== null;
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
        $id = PunchService::findEmployeeId($code);
        $key = 'portal:' . ($id ? 'e' . $id : 'c' . PunchService::normalizeCode($code));
        if (!Throttle::enter($key, $ip, 'portal:', self::MAX_FAILS_PER_CODE, self::MAX_FAILS_PER_IP, self::WINDOW_MINUTES)) {
            return ['ok' => false, 'error' => 'portal.err_locked'];
        }
        $row = $id ? Db::one('SELECT id, pin_hash, status, pin_temp FROM employees WHERE id = ?', [$id]) : null;
        static $dummy = null;
        $dummy ??= password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
        $hash = ($row && $row['pin_hash']) ? $row['pin_hash'] : $dummy;
        $pinOk = password_verify($pin, $hash) && $row !== null && $row['pin_hash'];
        if ($pinOk) {
            Throttle::clear($key);
        }
        if ($pinOk && $row['status'] !== 'active') {
            return ['ok' => false, 'error' => $row['status'] === 'suspended' ? 'portal.err_suspended' : 'portal.err_left'];
        }
        if ($pinOk && $row['pin_temp'] !== null && strtotime((string) $row['pin_temp']) < time() - \App\Services\AccessService::TEMP_DAYS * 86400) {
            return ['ok' => false, 'error' => 'portal.err_expired'];       // the message is too old: HR makes a new one
        }
        if (!$pinOk) {
            return ['ok' => false, 'error' => 'portal.err_credentials'];
        }
        session_regenerate_id(true);
        $_SESSION['emp'] = (int) $row['id'];
        $_SESSION['emp_pv'] = substr(hash('sha256', (string) $row['pin_hash']), 0, 16);          // the session ends when the PIN changes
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
