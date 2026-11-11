<?php
declare(strict_types=1);

use App\Core\Csrf;
use App\Core\I18n;
use App\Core\Settings;

function e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function t(string $key, array $vars = []): string
{
    return I18n::t($key, $vars);
}

/** Folder the site is served from ('' when it is the root, '/working' behind an Apache alias). */
function base_path(): string
{
    static $base = null;
    if ($base === null) {
        $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
        $base = ($dir === '/' || $dir === '.' || $dir === '\\') ? '' : rtrim($dir, '/');
    }
    return $base;
}

function url(string $path = ''): string
{
    return base_path() . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    return url('assets/' . $path) . '?v=' . ASSET_V;
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') === '443');
}

/** The address of the machine that connected. X-Forwarded-For is deliberately ignored: anybody can write it. */
function client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
}

function redirect(string $to): never
{
    header('Location: ' . (preg_match('#^https?://#', $to) ? $to : url($to)));
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = [$type, $message];
}

function flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function post(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function qs(string $key, string $default = ''): string
{
    $v = $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function json_out(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
}

function icon(string $name, string $class = ''): string
{
    return '<svg class="icon ' . e($class) . '" aria-hidden="true"><use href="#i-' . e($name) . '"/></svg>';
}

/** 2026-11-10 -> 10/11/2026 */
function fmt_date(?string $d): string
{
    if (!$d || $d === '0000-00-00') {
        return '';
    }
    $ts = strtotime(substr($d, 0, 10));
    return $ts ? date('d/m/Y', $ts) : '';
}

function fmt_time(?string $dt): string
{
    if (!$dt) {
        return '';
    }
    $ts = strtotime($dt);
    return $ts ? date('H:i', $ts) : '';
}

function fmt_dt(?string $dt): string
{
    return $dt ? fmt_date($dt) . ' ' . fmt_time($dt) : '';
}

/** 125 -> 2h05 */
function fmt_min(int $m): string
{
    if ($m <= 0) {
        return '0';
    }
    $h = intdiv($m, 60);
    $r = $m % 60;
    return $h > 0 ? $h . 'h' . str_pad((string) $r, 2, '0', STR_PAD_LEFT) : $r . ' min';
}

function money(float|string|null $v): string
{
    return number_format((float) $v, 2, '.', ' ') . ' ' . Settings::get('currency', 'DZD');
}

function weekday_name(int $n): string
{
    return t('weekday.' . $n);
}

/** Selected / checked attribute helpers for forms. */
function sel(mixed $a, mixed $b): string
{
    return (string) $a === (string) $b ? ' selected' : '';
}

function chk(bool $on): string
{
    return $on ? ' checked' : '';
}

/** True when $ip is inside one of the networks (one per line: 192.168.1.0/24 or a single address). */
function ip_in_nets(string $ip, string $nets): bool
{
    $ipBin = @inet_pton($ip);
    if ($ipBin === false) {
        return false;
    }
    foreach (preg_split('/[\s,;]+/', trim($nets)) ?: [] as $net) {
        if ($net === '') {
            continue;
        }
        [$addr, $bits] = array_pad(explode('/', $net, 2), 2, null);
        $netBin = @inet_pton($addr);
        if ($netBin === false || strlen($netBin) !== strlen($ipBin)) {
            continue;
        }
        $maxBits = strlen($netBin) * 8;
        $bits = $bits === null ? $maxBits : max(0, min($maxBits, (int) $bits));
        $bytes = intdiv($bits, 8);
        if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($netBin, 0, $bytes)) {
            continue;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rest)) & 0xFF;
        if ((ord($ipBin[$bytes]) & $mask) === (ord($netBin[$bytes]) & $mask)) {
            return true;
        }
    }
    return false;
}

/** True when there is no restriction, or the machine is the one running the platform, or $ip is inside one of the networks. */
function net_allows(string $nets, string $ip): bool
{
    $nets = trim($nets);
    if ($nets === '' || $ip === '127.0.0.1' || $ip === '::1') {
        return true;
    }
    return ip_in_nets($ip, $nets);
}

function is_private_ip(string $ip): bool
{
    return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
}

/** Distance in metres between two GPS points. */
function distance_m(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $r = 6371000.0;
    $p1 = deg2rad($lat1);
    $p2 = deg2rad($lat2);
    $dp = deg2rad($lat2 - $lat1);
    $dl = deg2rad($lng2 - $lng1);
    $a = sin($dp / 2) ** 2 + cos($p1) * cos($p2) * sin($dl / 2) ** 2;
    return 2 * $r * asin(min(1, sqrt($a)));
}

/** A phone number as WhatsApp and SMS want it: digits with the country code, no plus. 0550 12 34 56 -> 213550123456. null when it cannot be a phone number. */
function phone_international(string $phone, string $country = '213'): ?string
{
    $raw = trim($phone);
    $plus = str_starts_with($raw, '+');
    $d = preg_replace('/\D+/', '', $raw) ?? '';
    if ($d === '') {
        return null;
    }
    if ($plus) {
        // already international
    } elseif (str_starts_with($d, '00')) {
        $d = substr($d, 2);
    } elseif (str_starts_with($d, '0')) {
        $d = $country . substr($d, 1);
    } elseif (!str_starts_with($d, $country)) {
        $d = $country . $d;
    }
    return preg_match('/^[1-9]\d{7,14}$/', $d) === 1 ? $d : null;
}
