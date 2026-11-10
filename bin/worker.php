<?php
declare(strict_types=1);

// php bin/worker.php          keeps running: every minute creates the salary lines that became due and recalculates today and yesterday
// php bin/worker.php --once   does it once and stops (for the Windows Task Scheduler, every minute)
// The platform does the same when somebody opens the dashboard, so the worker only matters when nobody opens it.

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Services\AttendanceService;
use App\Services\PayrollService;

$once = in_array('--once', $argv, true);
do {
    try {
        $made = PayrollService::generateDue();
        AttendanceService::refreshRecent();
        echo '[' . date('Y-m-d H:i:s') . "] ok, salary lines created: $made\n";
    } catch (Throwable $e) {
        fwrite(STDERR, '[' . date('Y-m-d H:i:s') . '] ' . $e->getMessage() . "\n");
    }
    if (!$once) {
        sleep(60);
    }
} while (!$once);
