<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Settings;
use App\Core\View;
use App\Services\ClockService;

final class ClockController
{
    public static function page(): void
    {
        View::render('clock/page', [
            'title' => t('clock.title'), 'rules' => ClockService::rules(), 'q' => preg_replace('/[^A-Za-z0-9_-]/', '', qs('q')),
            'result' => null, 'company' => Settings::get('company_name'),
        ], 'layout_plain');
    }

    public static function submit(): void
    {
        $in = [
            'q' => preg_replace('/[^A-Za-z0-9_-]/', '', post('q')) ?? '', 'lat' => post('lat'), 'lng' => post('lng'),
            'selfie' => (string) ($_POST['selfie'] ?? ''),
        ];
        $res = ClockService::punch(post('code'), (string) ($_POST['pin'] ?? ''), $in, client_ip());
        $wantsJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
        if ($wantsJson) {
            if ($res['ok']) {
                json_out(['ok' => true, 'name' => $res['name'], 'direction' => $res['direction'], 'time' => $res['time'],
                    'message' => t($res['direction'] === 'in' ? 'clock.done_in' : 'clock.done_out', ['name' => $res['name'], 'time' => $res['time']])]);
            }
            json_out(['ok' => false, 'message' => t($res['error'], ['time' => $res['again'] ?? ''])], 422);
        }
        View::render('clock/page', [
            'title' => t('clock.title'), 'rules' => ClockService::rules(), 'q' => $in['q'], 'company' => Settings::get('company_name'),
            'result' => $res['ok']
                ? ['ok' => true, 'message' => t($res['direction'] === 'in' ? 'clock.done_in' : 'clock.done_out', ['name' => $res['name'], 'time' => $res['time']])]
                : ['ok' => false, 'message' => t($res['error'], ['time' => $res['again'] ?? ''])],
        ], 'layout_plain');
    }

    /** The address employees should open from their phones: the setting, or this computer's address on the network. */
    public static function publicBase(): string
    {
        $set = rtrim(trim((string) Settings::get('public_url')), '/');
        if ($set !== '' && preg_match('#^https?://[A-Za-z0-9.\-:\[\]]+(/[A-Za-z0-9_\-/]*)?$#', $set)) {
            return $set;
        }
        $env = (string) getenv('ATTENDANCE_PUBLIC_URL');                 // given by the desktop launcher: the address of this computer on the network
        if ($env !== '' && preg_match('#^https?://[A-Za-z0-9.\-:]+$#', $env)) {
            return $env . base_path();
        }
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        if (preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/', $host)) {
            $ip = gethostbyname((string) gethostname());
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && $ip !== '127.0.0.1') {
                $port = (int) ($_SERVER['SERVER_PORT'] ?? 80);
                $host = $ip . (in_array($port, [80, 443], true) ? '' : ':' . $port);
            }
        }
        return (is_https() ? 'https://' : 'http://') . preg_replace('#[^A-Za-z0-9.\-:\[\]]#', '', $host) . base_path();
    }

    public static function kiosk(): void
    {
        $base = self::publicBase();
        View::render('clock/kiosk', [
            'title' => t('nav.kiosk'), 'active' => 'kiosk', 'company' => Settings::get('company_name'),
            'base' => $base, 'local' => (bool) preg_match('#^https?://(localhost|127\.)#', $base), 'qrRequired' => Settings::bool('clock_require_qr'),
        ]);
    }

    public static function token(): void
    {
        json_out(['ok' => true, 'url' => self::publicBase() . '/clock?q=' . ClockService::qrToken(), 'time' => date('H:i:s')]);
    }
}
