<?php
declare(strict_types=1);

namespace App\Services;

use App\Controllers\ClockController;
use App\Core\Audit;
use App\Core\Auth;
use App\Core\Db;
use App\Core\I18n;
use App\Core\Settings;

/** The access of an employee to the portal and the web clock: a PIN made by the platform and a message to send with the link. */
final class AccessService
{
    public const TEMP_DAYS = 7;

    /** A new random PIN (6 digits, not a run like 111111 or 123456), stored hashed and marked temporary. Returns the PIN: it is shown once. */
    public static function issue(int $employeeId): ?string
    {
        if (!Db::val("SELECT 1 FROM employees WHERE id = ? AND status = 'active'", [$employeeId])) {
            return null;
        }
        do {
            $pin = (string) random_int(100000, 999999);
        } while (preg_match('/^(\d)\1+$/', $pin) === 1 || str_contains('0123456789012345678909876543210', $pin));
        Db::exec('UPDATE employees SET pin_hash = ?, pin_temp = ? WHERE id = ?', [Auth::hash($pin), date('Y-m-d H:i:s'), $employeeId]);
        Audit::log('employee.access', 'employee', $employeeId, ['by' => 'message']);
        $_SESSION['access'][$employeeId] = ['pin' => $pin, 'at' => time()];
        return $pin;
    }

    /** The PIN made a moment ago, for the message page (kept 15 minutes in the session of the person who issued it, then forgotten). */
    public static function recentPin(int $employeeId): ?string
    {
        $a = $_SESSION['access'][$employeeId] ?? null;
        if (!is_array($a) || time() - (int) $a['at'] > 900) {
            unset($_SESSION['access'][$employeeId]);
            return null;
        }
        return (string) $a['pin'];
    }

    /** The link the employee opens: the portal, with the employee number already typed. */
    public static function link(array $emp): string
    {
        return ClockController::publicBase() . '/me/login?c=' . rawurlencode((string) $emp['code']);
    }

    /** True when phones cannot open the address (it is "localhost"): the message would be useless. */
    public static function linkIsLocal(): bool
    {
        return (bool) preg_match('#^https?://(localhost|127\.|\[::1\])#', ClockController::publicBase());
    }

    public static function message(array $emp, string $pin, string $lang): string
    {
        return I18n::in($lang, 'access.msg', [
            'first' => $emp['first_name'], 'company' => (string) Settings::get('company_name'), 'url' => self::link($emp),
            'code' => $emp['code'], 'pin' => $pin, 'days' => self::TEMP_DAYS,
        ]);
    }

    /** @return array{wa:?string, sms:?string} links that open WhatsApp or the SMS application with the message already written */
    public static function links(array $emp, string $text): array
    {
        $num = phone_international((string) ($emp['phone'] ?? ''), (string) Settings::get('phone_country', '213'));
        if ($num === null) {
            return ['wa' => null, 'sms' => null];
        }
        return ['wa' => 'https://wa.me/' . $num . '?text=' . rawurlencode($text), 'sms' => 'sms:+' . $num . '?body=' . rawurlencode($text)];
    }
}
