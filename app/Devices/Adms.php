<?php
declare(strict_types=1);

namespace App\Devices;

use App\Core\Db;
use App\Core\Settings;
use App\Services\PunchService;

/**
 * "Push" protocol (ADMS / iClock) spoken by ZKTeco terminals and many clones: the DEVICE calls the server.
 * In the device menu (Communication > Cloud Server / ADMS) enter the address of this computer and its port;
 * the device then introduces itself, asks for its settings and sends every new punch.
 */
final class Adms
{
    /** verify type sent by the device -> how the person identified themselves */
    private const VERIFY = [0 => 'pin', 1 => 'finger', 2 => 'card', 3 => 'pin', 4 => 'card', 15 => 'face', 25 => 'palm', 35 => 'face'];
    /** punch status sent by the device -> direction (breaks and overtime flags are left unknown: the calculator uses first and last punch) */
    private const STATUS = [0 => 'in', 1 => 'out', 4 => 'in', 5 => 'out'];

    /** @return array<int, array{code:string, ts:int, method:string, direction:string}> */
    public static function parseAttLog(string $body): array
    {
        $rows = [];
        foreach (preg_split('/\r\n|\r|\n/', $body) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (stripos($line, 'ATTLOG') === 0) {
                $line = trim(substr($line, 6));
            }
            $f = preg_split('/\t+/', $line) ?: [];
            if (count($f) < 2 && preg_match('/^(\S+)\s+(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2})\s*(.*)$/', $line, $m)) {
                $f = array_merge([$m[1], $m[2]], preg_split('/\s+/', trim($m[3])) ?: []);
            }
            if (count($f) < 2) {
                continue;
            }
            $ts = strtotime(trim($f[1]));
            $code = trim($f[0]);
            if ($ts === false || $code === '') {
                continue;
            }
            $status = isset($f[2]) && is_numeric($f[2]) ? (int) $f[2] : -1;
            $verify = isset($f[3]) && is_numeric($f[3]) ? (int) $f[3] : -1;
            $rows[] = ['code' => $code, 'ts' => $ts, 'method' => self::VERIFY[$verify] ?? 'other', 'direction' => self::STATUS[$status] ?? 'unknown'];
        }
        return $rows;
    }

    /** "USER PIN=7<TAB>Name=Ali<TAB>Pri=0<TAB>Passwd=<TAB>Card=123" -> people the device knows. */
    public static function parseUsers(string $body): array
    {
        $users = [];
        foreach (preg_split('/\r\n|\r|\n/', $body) ?: [] as $line) {
            if (!preg_match('/PIN=([^\t\r\n]+)/', $line, $m)) {
                continue;
            }
            $u = ['code' => trim($m[1]), 'name' => '', 'card' => '', 'privilege' => 0];
            if (preg_match('/Name=([^\t\r\n]*)/', $line, $n)) {
                $u['name'] = trim($n[1]);
            }
            if (preg_match('/Card=([^\t\r\n]*)/', $line, $c)) {
                $u['card'] = trim($c[1]);
            }
            if (preg_match('/Pri=(\d+)/', $line, $p)) {
                $u['privilege'] = (int) $p[1];
            }
            if ($u['code'] !== '') {
                $users[] = $u;
            }
        }
        return $users;
    }

    /** Finds the device by serial number or registers it: this is the automatic recognition. */
    public static function register(string $serial, string $ip, array $info = []): ?array
    {
        $serial = mb_substr(preg_replace('/[^A-Za-z0-9._-]/', '', $serial) ?? '', 0, 60);
        if ($serial === '') {
            return null;
        }
        $dev = Db::one('SELECT * FROM devices WHERE serial = ?', [$serial]);
        $now = date('Y-m-d H:i:s');
        if ($dev === null) {
            // anybody on the network can knock: never let strangers fill the table
            if ((int) Db::val('SELECT COUNT(*) FROM devices') >= 40 || (int) Db::val('SELECT COUNT(*) FROM devices WHERE approved = 0') >= 10) {
                return null;
            }
            $approved = Settings::bool('auto_approve_devices') && is_private_ip($ip) ? 1 : 0;
            Db::exec(
                'INSERT INTO devices (name, brand, protocol, serial, ip, model, approved, enabled, last_seen, created_at) VALUES (?, ?, \'adms\', ?, ?, ?, ?, 1, ?, ?)',
                ['Terminal ' . $serial, 'ZKTeco / ADMS', $serial, $ip, $info['model'] ?? null, $approved, $now, $now]
            );
            return Db::one('SELECT * FROM devices WHERE serial = ?', [$serial]);
        }
        Db::exec('UPDATE devices SET ip = ?, last_seen = ?, model = COALESCE(?, model), last_error = NULL WHERE id = ?', [$ip, $now, $info['model'] ?? null, $dev['id']]);
        return Db::one('SELECT * FROM devices WHERE id = ?', [$dev['id']]);
    }

    /** What the device asks for when it starts: how often to send, which tables. */
    public static function optionsReply(string $serial, ?string $stamp): string
    {
        return implode("\n", [
            'GET OPTION FROM: ' . $serial,
            'ATTLOGStamp=' . ($stamp !== null && $stamp !== '' ? $stamp : 'None'),
            'OPERLOGStamp=9999',
            'ATTPHOTOStamp=None',
            'ErrorDelay=30',
            'Delay=10',
            'TransTimes=00:00;14:05',
            'TransInterval=1',
            'TransFlag=TransData AttLog	OpLog	EnrollUser	ChgUser',
            'Realtime=1',
            'Encrypt=None',
            '',
        ]);
    }

    /** Stores the punches a device sent. @return array{inserted:int, duplicates:int, invalid:int, unmatched:int} */
    public static function storePunches(array $device, string $body): array
    {
        $rows = array_slice(self::parseAttLog($body), 0, 5000);                       // a terminal sends a few lines at a time
        $oldest = time() - 62 * 86400;                                                 // a terminal that was offline for weeks may still send old lines, a forged year 2000 may not
        $rows = array_values(array_filter($rows, static fn (array $r): bool => (int) $r['ts'] >= $oldest));
        $sum = PunchService::recordMany($rows, (int) $device['id']);
        Db::exec('UPDATE devices SET last_sync = ?, punches_total = punches_total + ? WHERE id = ?', [date('Y-m-d H:i:s'), $sum['inserted'], $device['id']]);
        return $sum;
    }

    public static function storeUsers(array $device, string $body): int
    {
        $n = 0;
        foreach (self::parseUsers($body) as $u) {
            Db::exec(
                'INSERT INTO device_users (device_id, device_user_id, name, card, privilege, seen_at) VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE name = VALUES(name), card = VALUES(card), privilege = VALUES(privilege), seen_at = VALUES(seen_at)',
                [$device['id'], mb_substr($u['code'], 0, 30), mb_substr($u['name'], 0, 120), mb_substr($u['card'], 0, 30), $u['privilege'], date('Y-m-d H:i:s')]
            );
            $n++;
        }
        return $n;
    }
}
