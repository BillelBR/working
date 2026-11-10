<?php
declare(strict_types=1);

// php bin/install.php --company="My Company" --admin=admin --password=Secret123 [--db=attendance] [--db-user=root] [--db-pass=] [--db-host=127.0.0.1] [--lang=ar] [--demo]
// Same as the web wizard, from the command line (handy for tests and for installing on many computers).

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Services\Installer;

$o = getopt('', ['company:', 'admin:', 'password:', 'db::', 'db-user::', 'db-pass::', 'db-host::', 'db-port::', 'lang::', 'tz::', 'name::', 'demo']);
$res = Installer::run([
    'company' => $o['company'] ?? '', 'admin_user' => $o['admin'] ?? '', 'admin_pass' => $o['password'] ?? '', 'admin_name' => $o['name'] ?? '',
    'db_name' => $o['db'] ?? 'attendance', 'db_user' => $o['db-user'] ?? 'root', 'db_pass' => $o['db-pass'] ?? '', 'db_host' => $o['db-host'] ?? '127.0.0.1', 'db_port' => $o['db-port'] ?? '3306',
    'lang' => $o['lang'] ?? 'en', 'timezone' => $o['tz'] ?? 'Africa/Algiers', 'demo' => isset($o['demo']),
]);
if (!$res['ok']) {
    fwrite(STDERR, 'Install failed: ' . t($res['error']) . ($res['detail'] !== '' ? ' (' . $res['detail'] . ')' : '') . "\n");
    exit(1);
}
echo "Installed.\n";
