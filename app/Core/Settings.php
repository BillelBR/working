<?php
declare(strict_types=1);

namespace App\Core;

/** Key/value settings stored in the database, with defaults. */
final class Settings
{
    public const DEFAULTS = [
        'company_name' => 'My Company',
        'default_lang' => 'ar',
        'timezone' => 'Africa/Algiers',
        'currency' => 'DZD',
        'pay_day' => '28',              // day of the month the salary is due; 0 = last day of the month
        'payroll_start' => '',          // first month (YYYY-MM) that gets payment rows
        'statement_seq' => '0',
        'dedupe_minutes' => '5',        // two punches closer than this count as one
        'window_before' => '180',       // minutes before the shift start that still belong to that day
        'window_after' => '360',        // minutes after the shift end that still belong to that day
        'clock_enabled' => '1',
        'clock_require_qr' => '0',
        'clock_require_selfie' => '0',
        'clock_geo_enabled' => '0',
        'clock_lat' => '',
        'clock_lng' => '',
        'clock_radius' => '150',
        'clock_allowed_nets' => '',     // one network per line: 192.168.1.0/24 or a single address
        'public_url' => '',             // address employees open on their phones, e.g. http://192.168.1.10:8080
        'portal_enabled' => '1',        // employees can sign in to see their own attendance and ask for leave
        'portal_allowed_nets' => '',    // same format as clock_allowed_nets; empty = everywhere
        'annual_leave_days' => '30',    // yearly allowance, counted in calendar days
        'auto_approve_devices' => '0',
        'gate_enabled' => '1',          // entrance camera page (/gate)
        'gate_qr' => '1',               // employee shows a printed QR badge
        'gate_face' => '1',             // face recognition
        'gate_hand' => '0',             // hand (finger proportions): less precise than a face, off until the company chooses it
        'gate_speak' => '1',            // the page speaks the result
        'gate_photo' => '1',            // keep the photo of every try (proof for HR)
        'gate_face_distance' => '0.50', // largest distance still accepted as the same face (smaller = stricter)
        'gate_hand_distance' => '0.035',
        'gate_liveness' => '1',         // proof of life at the door: 0 = none, 1 = one random head turn, 2 = a turn to each side (hand: close and open it)
        'phone_country' => '213',       // country code put in front of local phone numbers for WhatsApp / SMS (213 = Algeria)
        'company_logo' => '',           // file name inside storage/logo/ (png, jpg or webp)
        'badge_color' => '#5b45f0',     // main colour of the printed badges
        'badge_note' => '',             // text on the back of the badge (empty = the standard sentence)

        'last_recalc' => '0',
        'schema_version' => '1',
    ];

    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache === null) {
            self::$cache = [];
            foreach (Db::all('SELECT k, v FROM settings') as $r) {
                self::$cache[$r['k']] = $r['v'];
            }
        }
        return self::$cache;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $all = self::all();
        if (array_key_exists($key, $all) && $all[$key] !== null) {
            return $all[$key];
        }
        return self::DEFAULTS[$key] ?? $default;
    }

    public static function int(string $key, int $default = 0): int
    {
        $v = self::get($key);
        return ($v === null || $v === '') ? $default : (int) $v;
    }

    public static function bool(string $key): bool
    {
        return self::get($key) === '1';
    }

    public static function set(string $key, ?string $value): void
    {
        Db::exec('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$key, $value]);
        self::$cache = null;
    }

    public static function forget(): void
    {
        self::$cache = null;
    }
}
