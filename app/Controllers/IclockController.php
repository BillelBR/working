<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Db;
use App\Devices\Adms;

/**
 * The address a ZKTeco-style terminal calls (ADMS / iClock push). Plain text in, plain text out.
 *   GET  /iclock/cdata?SN=..            the terminal says hello and asks for its settings
 *   POST /iclock/cdata?SN=..&table=..   the terminal sends punches (ATTLOG) or people (OPERLOG / USERINFO)
 *   GET  /iclock/getrequest?SN=..       the terminal asks if the server has a command for it
 * A device the owner has not approved gets 403 on POST: it keeps its records and sends them again once approved, so nothing is lost.
 */
final class IclockController
{
    private static function text(string $body, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        echo $body;
        exit;
    }

    private static function serial(): string
    {
        $sn = $_GET['SN'] ?? $_GET['sn'] ?? '';
        return is_string($sn) ? $sn : '';
    }

    private static function body(): string
    {
        return (string) file_get_contents('php://input', false, null, 0, 5 * 1024 * 1024);
    }

    public static function cdata(): void
    {
        $serial = self::serial();
        $info = [];
        if (isset($_GET['INFO']) && is_string($_GET['INFO'])) {
            $parts = explode(',', $_GET['INFO']);
            $info['model'] = mb_substr(trim($parts[0] ?? ''), 0, 80) ?: null;
        }
        $dev = Adms::register($serial, client_ip(), $info);
        if ($dev === null) {
            self::text('ERROR: no serial number', 400);
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            self::text(Adms::optionsReply($dev['serial'], $dev['att_stamp']));
        }

        if (!(int) $dev['approved'] || !(int) $dev['enabled']) {
            self::text('UNAPPROVED', 403);
        }
        $table = strtoupper((string) ($_GET['table'] ?? ''));
        $body = self::body();
        if ($table === 'ATTLOG') {
            $sum = Adms::storePunches($dev, $body);
            $stamp = (string) ($_GET['Stamp'] ?? '');
            if ($stamp !== '' && preg_match('/^\d{1,20}$/', $stamp)) {
                Db::exec('UPDATE devices SET att_stamp = ? WHERE id = ?', [$stamp, $dev['id']]);
            }
            self::text('OK: ' . ($sum['inserted'] + $sum['duplicates']));
        }
        if ($table === 'OPERLOG' || $table === 'USERINFO') {
            self::text('OK: ' . Adms::storeUsers($dev, $body));
        }
        self::text('OK');
    }

    public static function getrequest(): void
    {
        $dev = Adms::register(self::serial(), client_ip());
        self::text($dev === null ? 'ERROR' : 'OK');
    }

    public static function devicecmd(): void
    {
        Adms::register(self::serial(), client_ip());
        self::text('OK');
    }
}
