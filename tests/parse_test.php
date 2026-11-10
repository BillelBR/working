<?php
declare(strict_types=1);

// php tests/parse_test.php : device protocol lines and import files (pure functions, no database).

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Devices\Adms;
use App\Devices\CsvImporter;

date_default_timezone_set('Africa/Algiers');
$fails = 0;
$total = 0;
function check(string $name, mixed $got, mixed $want): void
{
    global $fails, $total;
    $total++;
    if ($got !== $want) {
        $fails++;
        echo "FAIL  $name\n      got  " . json_encode($got) . "\n      want " . json_encode($want) . "\n";
    }
}
$ts = static fn (string $s): int => strtotime($s);

// ---- ADMS punch lines as a ZKTeco terminal sends them (tab separated)
$body = "1\t2026-11-09 07:55:12\t0\t1\t0\t0\t0\n2\t2026-11-09 08:03:40\t0\t15\t0\n1\t2026-11-09 16:02:01\t1\t1\t0\n\n007\t2026-11-09 08:00:00\t4\t2\n";
$rows = Adms::parseAttLog($body);
check('adms: 4 lines', count($rows), 4);
check('adms: finger check-in', $rows[0], ['code' => '1', 'ts' => $ts('2026-11-09 07:55:12'), 'method' => 'finger', 'direction' => 'in']);
check('adms: face', $rows[1]['method'], 'face');
check('adms: check-out', $rows[2]['direction'], 'out');
check('adms: card + overtime-in', [$rows[3]['code'], $rows[3]['method'], $rows[3]['direction']], ['007', 'card', 'in']);
check('adms: garbage ignored', Adms::parseAttLog("hello\n\t\t\nnothing here"), []);
check('adms: prefix ATTLOG tolerated', count(Adms::parseAttLog("ATTLOG 5\t2026-11-09 09:00:00\t0\t1")), 1);
check('adms: space separated fallback', Adms::parseAttLog("9 2026-11-09 09:00:00 1 1")[0]['code'] ?? null, '9');
check('adms: unknown status = unknown direction', Adms::parseAttLog("3\t2026-11-09 09:00:00\t3\t1")[0]['direction'], 'unknown');

$users = Adms::parseUsers("USER PIN=7\tName=Ali Ben Salah\tPri=0\tPasswd=\tCard=12345\tGrp=1\nUSER PIN=8\tName=Sara\nsomething else\nUSER PIN=\tName=Nobody");
check('adms users: two valid', count($users), 2);
check('adms users: fields', $users[0], ['code' => '7', 'name' => 'Ali Ben Salah', 'card' => '12345', 'privilege' => 0]);

$opts = Adms::optionsReply('SN1', null);
check('adms options: first line', explode("\n", $opts)[0], 'GET OPTION FROM: SN1');
check('adms options: sends everything the first time', str_contains($opts, 'ATTLOGStamp=None'), true);
check('adms options: resumes from the stamp', str_contains(Adms::optionsReply('SN1', '12345'), 'ATTLOGStamp=12345'), true);

// ---- files exported from any software
$dat = "     1\t2026-11-09 07:55:12\t1\t1\t0\t0\n     2\t2026-11-09 08:03:40\t1\t1\t0\t0\n";
$r = CsvImporter::parse($dat);
check('dat (usb export): no header, tab', [count($r['rows']), $r['delimiter'], $r['header'], $r['rows'][0]['code']], [2, 'tab', false, '1']);

$csv = "ID,Date,Time,Status\n12,09/11/2026,07:58,In\n12,09/11/2026,16:10,Out\n13,09/11/2026,08:20,C/In\n";
$r = CsvImporter::parse($csv);
check('csv: header, separate date and time columns', [count($r['rows']), $r['header'], $r['rows'][0]['ts'], $r['rows'][1]['direction']], [3, true, $ts('2026-11-09 07:58:00'), 'out']);

$semi = "Matricule;Date/Heure\n5;09/11/2026 08:00:00\n5;09/11/2026 17:00:00\n";
$r = CsvImporter::parse($semi);
check('csv: semicolon, french headers', [count($r['rows']), $r['delimiter']], [2, ';']);

$bom = "\xEF\xBB\xBFUser ID,Check Time\n100,2026-11-09 07:00:00\n";
check('csv: byte order mark + english headers', CsvImporter::parse($bom)['rows'][0]['code'] ?? null, '100');

$bad = "ID,Date\n1,not a date\n2,\n";
check('csv: nothing valid -> error', CsvImporter::parse($bad)['error'] !== '', true);
check('csv: empty file -> error', CsvImporter::parse('')['error'], 'import.err_empty');
check('csv: unrecognisable columns', CsvImporter::parse("foo,bar\n1,2\n")['error'], 'import.err_columns');

$mixed = "ID,Time\n1,2026-11-09 08:00:00\n1,garbage\n2,2026-11-09 08:01:00\n";
$r = CsvImporter::parse($mixed);
check('csv: bad lines skipped and counted', [count($r['rows']), $r['skipped']], [2, 1]);

check('date: 31/02 is not a date', CsvImporter::parseDate('31/02/2026 08:00'), null);
check('date: iso with T', CsvImporter::parseDate('2026-11-09T08:00:00'), $ts('2026-11-09 08:00:00'));

// ---- network and position helpers
check('net: inside /24', ip_in_nets('192.168.1.77', '192.168.1.0/24'), true);
check('net: outside /24', ip_in_nets('192.168.2.77', '192.168.1.0/24'), false);
check('net: exact address', ip_in_nets('10.0.0.5', "10.0.0.4\n10.0.0.5"), true);
check('net: /20 boundary', [ip_in_nets('10.0.15.255', '10.0.0.0/20'), ip_in_nets('10.0.16.0', '10.0.0.0/20')], [true, false]);
check('net: /0 matches all', ip_in_nets('8.8.8.8', '0.0.0.0/0'), true);
check('net: garbage never matches', ip_in_nets('not-an-ip', '192.168.1.0/24'), false);
check('net: ipv6', ip_in_nets('fd00::1234', 'fd00::/8'), true);
check('private ip', [is_private_ip('192.168.1.5'), is_private_ip('127.0.0.1'), is_private_ip('8.8.8.8')], [true, true, false]);
check('distance: 0 m', round(distance_m(36.75, 3.05, 36.75, 3.05)), 0.0);
check('distance: ~111 m for 0.001 degree latitude', abs(distance_m(36.750, 3.05, 36.751, 3.05) - 111.2) < 1.0, true);

echo "\n" . ($total - $fails) . " / $total checks passed\n";
exit($fails === 0 ? 0 : 1);
