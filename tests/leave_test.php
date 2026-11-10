<?php
declare(strict_types=1);

// php tests/leave_test.php : the pure parts of leave handling (day counting, year balance split). The database parts are covered by the browser tests.

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Services\LeaveService as L;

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

check('one day', L::days('2026-11-09', '2026-11-09'), 1);
check('a week', L::days('2026-11-09', '2026-11-15'), 7);
check('across a month end', L::days('2026-10-30', '2026-11-02'), 4);
check('across a leap day', L::days('2028-02-28', '2028-03-01'), 3);
check('across a year end', L::days('2026-12-30', '2027-01-02'), 4);

check('inside the year', L::daysInYear('2026-03-01', '2026-03-10', 2026), 10);
check('starts last year', L::daysInYear('2025-12-28', '2026-01-03', 2026), 3);
check('ends next year', L::daysInYear('2026-12-28', '2027-01-03', 2026), 4);
check('the same leave counts in both years', L::daysInYear('2026-12-28', '2027-01-03', 2027), 3);
check('not in this year at all', L::daysInYear('2025-05-01', '2025-05-10', 2026), 0);
check('spans the whole year', L::daysInYear('2025-12-01', '2027-02-01', 2026), 365);

echo "\n" . ($total - $fails) . " / $total checks passed\n";
exit($fails === 0 ? 0 : 1);
