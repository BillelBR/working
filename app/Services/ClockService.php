<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Db;
use App\Core\Settings;

/**
 * The web clock page, used when there is no device (or as a second door). Every check is a company setting:
 * allowed network, rotating QR code on a screen at the entrance, GPS circle, selfie. The PIN is always required.
 */
final class ClockService
{
    private const QR_WINDOW_SECONDS = 60;
    private const QR_WINDOWS_ACCEPTED = 5;       // a code lives 5 minutes: long enough to type the PIN
    private const MAX_FAILS_PER_CODE = 5;
    private const MAX_FAILS_PER_IP = 20;
    private const FAIL_WINDOW_MINUTES = 15;
    private const MAX_SELFIE_BYTES = 400000;

    public static function qrToken(int $windowOffset = 0): string
    {
        $slot = intdiv(time(), self::QR_WINDOW_SECONDS) - $windowOffset;
        $mac = hash_hmac('sha256', 'clock:' . $slot, (string) Config::get('secret', ''), true);
        return substr(rtrim(strtr(base64_encode($mac), '+/', '-_'), '='), 0, 20);
    }

    public static function qrValid(string $token): bool
    {
        if ($token === '') {
            return false;
        }
        for ($i = 0; $i < self::QR_WINDOWS_ACCEPTED; $i++) {
            if (hash_equals(self::qrToken($i), $token)) {
                return true;
            }
        }
        return false;
    }

    /** Everything the page needs to know about the rules in force. */
    public static function rules(): array
    {
        return [
            'enabled' => Settings::bool('clock_enabled'),
            'qr' => Settings::bool('clock_require_qr'),
            'selfie' => Settings::bool('clock_require_selfie'),
            'geo' => Settings::bool('clock_geo_enabled') && is_numeric(Settings::get('clock_lat')) && is_numeric(Settings::get('clock_lng')),
            'nets' => trim((string) Settings::get('clock_allowed_nets')),
        ];
    }

    private static function allowedHere(string $nets, string $ip): bool
    {
        if ($nets === '') {
            return true;
        }
        if ($ip === '127.0.0.1' || $ip === '::1') {
            return true;                              // the machine that runs the platform
        }
        return ip_in_nets($ip, $nets);
    }

    /**
     * @param array{q?:string, lat?:string, lng?:string, selfie?:string} $in
     * @return array{ok:bool, error?:string, name?:string, direction?:string, time?:string, again?:string}
     */
    public static function punch(string $code, string $pin, array $in, string $ip): array
    {
        $rules = self::rules();
        if (!$rules['enabled']) {
            return ['ok' => false, 'error' => 'clock.err_disabled'];
        }
        if (!self::allowedHere($rules['nets'], $ip)) {
            return ['ok' => false, 'error' => 'clock.err_network'];
        }
        if ($rules['qr'] && !self::qrValid((string) ($in['q'] ?? ''))) {
            return ['ok' => false, 'error' => 'clock.err_qr'];
        }

        $geo = null;
        if ($rules['geo']) {
            $lat = $in['lat'] ?? '';
            $lng = $in['lng'] ?? '';
            if (!is_numeric($lat) || !is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
                return ['ok' => false, 'error' => 'clock.err_geo_missing'];
            }
            $dist = distance_m((float) Settings::get('clock_lat'), (float) Settings::get('clock_lng'), (float) $lat, (float) $lng);
            if ($dist > max(20, Settings::int('clock_radius', 150))) {
                return ['ok' => false, 'error' => 'clock.err_geo'];
            }
            $geo = ['lat' => round((float) $lat, 6), 'lng' => round((float) $lng, 6), 'm' => (int) round($dist)];
        }

        $selfie = null;
        if ($rules['selfie']) {
            $selfie = self::decodeSelfie((string) ($in['selfie'] ?? ''));
            if ($selfie === null) {
                return ['ok' => false, 'error' => 'clock.err_selfie'];
            }
        }

        $code = mb_substr(trim($code), 0, 30);
        $since = date('Y-m-d H:i:s', time() - self::FAIL_WINDOW_MINUTES * 60);
        $failsIp = (int) Db::val("SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND username LIKE 'clock:%' AND attempted_at >= ?", [$ip, $since]);
        $failsCode = (int) Db::val('SELECT COUNT(*) FROM login_attempts WHERE username = ? AND attempted_at >= ?', ['clock:' . $code, $since]);
        if ($failsIp >= self::MAX_FAILS_PER_IP || $failsCode >= self::MAX_FAILS_PER_CODE) {
            return ['ok' => false, 'error' => 'clock.err_locked'];
        }

        $empId = PunchService::findEmployeeId($code);
        $emp = $empId ? Db::one("SELECT id, code, first_name, last_name, pin_hash, status FROM employees WHERE id = ?", [$empId]) : null;
        static $dummy = null;
        $dummy ??= password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
        $hash = ($emp && $emp['pin_hash']) ? $emp['pin_hash'] : $dummy;
        $ok = password_verify($pin, $hash) && $emp !== null && $emp['pin_hash'] && $emp['status'] === 'active';
        if (!$ok) {
            Db::exec('INSERT INTO login_attempts (ip, username, attempted_at) VALUES (?, ?, ?)', [$ip, 'clock:' . $code, date('Y-m-d H:i:s')]);
            return ['ok' => false, 'error' => 'clock.err_credentials'];
        }

        $now = time();
        $dedupe = Settings::int('dedupe_minutes', 5);
        $last = Db::one('SELECT punched_at, direction FROM punches WHERE employee_id = ? AND punched_at >= ? ORDER BY punched_at DESC LIMIT 1', [$emp['id'], date('Y-m-d H:i:s', $now - 18 * 3600)]);
        if ($last && $now - strtotime($last['punched_at']) < $dedupe * 60) {
            return ['ok' => false, 'error' => 'clock.err_recent', 'again' => fmt_time($last['punched_at'])];
        }
        $direction = ($last && $last['direction'] === 'in') ? 'out' : 'in';

        $meta = ['ip' => $ip];
        if ($geo) {
            $meta['gps'] = $geo;
        }
        if ($selfie !== null) {
            $meta['selfie'] = self::saveSelfie($selfie, (int) $emp['id'], $now);
        }
        $res = PunchService::record($emp['code'], $now, 0, 'web', $direction, $meta);
        if (!$res['inserted']) {
            return ['ok' => false, 'error' => 'clock.err_recent', 'again' => fmt_time(date('Y-m-d H:i:s', $now))];
        }
        Db::exec('DELETE FROM login_attempts WHERE username = ?', ['clock:' . $code]);
        return ['ok' => true, 'name' => trim($emp['first_name'] . ' ' . $emp['last_name']), 'direction' => $direction, 'time' => date('H:i', $now)];
    }

    /** @return ?string raw JPEG bytes */
    private static function decodeSelfie(string $dataUrl): ?string
    {
        if (!preg_match('#^data:image/jpeg;base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
            return null;
        }
        $bin = base64_decode($m[1], true);
        if ($bin === false || strlen($bin) < 1000 || strlen($bin) > self::MAX_SELFIE_BYTES || substr($bin, 0, 3) !== "\xFF\xD8\xFF") {
            return null;
        }
        return $bin;
    }

    private static function saveSelfie(string $bin, int $employeeId, int $ts): string
    {
        $dir = ROOT . '/storage/selfies/' . date('Y-m', $ts);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $name = $employeeId . '-' . date('Ymd-His', $ts) . '-' . bin2hex(random_bytes(3)) . '.jpg';
        file_put_contents($dir . '/' . $name, $bin);
        return date('Y-m', $ts) . '/' . $name;
    }
}
