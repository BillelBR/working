<?php
declare(strict_types=1);

// php bin/recalc.php [--from=2026-10-01] [--to=2026-10-31] [--force]
// Recalculates attendance from the punches. --force also replaces days that were edited by hand.

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Services\AttendanceService;

$o = getopt('', ['from::', 'to::', 'force']);
$from = $o['from'] ?? date('Y-m-d', strtotime('-30 days'));
$to = $o['to'] ?? date('Y-m-d');
$n = AttendanceService::recalcAll($from, $to, isset($o['force']));
echo "$n day(s) recalculated between $from and $to\n";
