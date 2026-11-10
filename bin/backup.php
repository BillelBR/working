<?php
declare(strict_types=1);

// php bin/backup.php [--keep=30]
// Writes the whole database to storage/backups/attendance-YYYYMMDD-HHMM.sql and keeps the last 30 copies.
// Schedule it every night with the Windows Task Scheduler. Copy the folder to a USB key or another computer from time to time:
// a backup on the same disk does not survive a dead disk.

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Config;

if (!Config::installed()) {
    fwrite(STDERR, "Not installed yet.\n");
    exit(1);
}
$o = getopt('', ['keep::']);
$keep = max(1, (int) ($o['keep'] ?? 30));
$db = (array) Config::get('db');
$candidates = [getenv('MYSQLDUMP') ?: '', 'C:\\xampp\\mysql\\bin\\mysqldump.exe', 'mysqldump'];
$dump = null;
foreach ($candidates as $c) {
    if ($c !== '' && ($c === 'mysqldump' || is_file($c))) {
        $dump = $c;
        break;
    }
}
if ($dump === null) {
    fwrite(STDERR, "mysqldump not found. Set the MYSQLDUMP environment variable to its full path.\n");
    exit(1);
}
$dir = ROOT . '/storage/backups';
if (!is_dir($dir)) {
    mkdir($dir, 0775, true);
}
$file = $dir . '/attendance-' . date('Ymd-Hi') . '.sql';
$cmd = [$dump, '--host=' . $db['host'], '--port=' . (int) $db['port'], '--user=' . $db['user'], '--default-character-set=utf8mb4',
    '--single-transaction', '--routines', '--result-file=' . $file, $db['name']];
$proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['MYSQL_PWD' => (string) $db['pass'], 'PATH' => (string) getenv('PATH'), 'SystemRoot' => (string) getenv('SystemRoot')]);
if (!is_resource($proc)) {
    fwrite(STDERR, "Cannot start mysqldump.\n");
    exit(1);
}
$err = stream_get_contents($pipes[2]);
stream_get_contents($pipes[1]);
$code = proc_close($proc);
if ($code !== 0 || !is_file($file) || filesize($file) < 500) {
    @unlink($file);
    fwrite(STDERR, "Backup failed: " . trim($err) . "\n");
    exit(1);
}
$all = glob($dir . '/attendance-*.sql') ?: [];
sort($all);
foreach (array_slice($all, 0, max(0, count($all) - $keep)) as $old) {
    @unlink($old);
}
echo 'Backup written: ' . $file . ' (' . round(filesize($file) / 1024) . " KB)\n";
