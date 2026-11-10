<?php
declare(strict_types=1);

// php tests/calc_test.php : checks every rule of the attendance calculator with plain arrays (no database).

require __DIR__ . '/../app/Services/AttendanceCalculator.php';

use App\Services\AttendanceCalculator as C;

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

$day = ['start_time' => '08:00:00', 'end_time' => '16:00:00', 'break_minutes' => 60, 'grace_late' => 10, 'grace_early' => 0,
    'workdays' => '0,1,2,3,4', 'overtime_enabled' => 1, 'overtime_min' => 30];
$night = ['start_time' => '22:00:00', 'end_time' => '06:00:00'] + $day;

$mon = '2026-11-09';   // Monday (workday)
$fri = '2026-11-13';   // Friday (off in a Sunday-Thursday week)
$ts = fn(string $d, string $t) => strtotime("$d $t");
$ctx = fn(array $o = []) => $o + ['now' => $ts('2026-11-20', '12:00'), 'dedupe' => 5, 'after' => 360, 'holiday' => null, 'leave' => false, 'forced_off' => false];

// 1. normal day
$r = C::compute($mon, $day, [$ts($mon, '07:55'), $ts($mon, '16:05')], $ctx());
check('normal: status', $r['status'], 'present');
check('normal: late', $r['late'], 0);
check('normal: early', $r['early'], 0);
check('normal: overtime', $r['overtime'], 0);
check('normal: worked (8h10 minus 1h break)', $r['worked'], 430);
check('normal: scheduled', $r['scheduled'], 420);

// 2. grace period: 8:10 is on time, 8:11 is late from the start
check('grace: 08:10 not late', C::compute($mon, $day, [$ts($mon, '08:10'), $ts($mon, '16:00')], $ctx())['late'], 0);
check('grace: 08:11 late 11', C::compute($mon, $day, [$ts($mon, '08:11'), $ts($mon, '16:00')], $ctx())['late'], 11);
check('late 40', C::compute($mon, $day, [$ts($mon, '08:40'), $ts($mon, '16:00')], $ctx())['late'], 40);

// 3. early leave
$r = C::compute($mon, $day, [$ts($mon, '08:00'), $ts($mon, '15:30')], $ctx());
check('early 30', $r['early'], 30);
check('early: worked', $r['worked'], 390);

// 4. overtime threshold: 16:29 none, 16:30 counts from the end
check('overtime: 29 min none', C::compute($mon, $day, [$ts($mon, '08:00'), $ts($mon, '16:29')], $ctx())['overtime'], 0);
check('overtime: 30 min', C::compute($mon, $day, [$ts($mon, '08:00'), $ts($mon, '16:30')], $ctx())['overtime'], 30);
check('overtime: 2h', C::compute($mon, $day, [$ts($mon, '08:00'), $ts($mon, '18:00')], $ctx())['overtime'], 120);
$noOt = ['overtime_enabled' => 0] + $day;
check('overtime disabled', C::compute($mon, $noOt, [$ts($mon, '08:00'), $ts($mon, '18:00')], $ctx())['overtime'], 0);

// 5. duplicate punches (finger pressed twice) count once
$r = C::compute($mon, $day, [$ts($mon, '08:00'), $ts($mon, '08:02'), $ts($mon, '16:00'), $ts($mon, '16:01')], $ctx());
check('dedupe: count', $r['punch_count'], 2);
check('dedupe: status', $r['status'], 'present');

// 6. lunch punches: first and last decide, the break is the shift's fixed break
$r = C::compute($mon, $day, [$ts($mon, '08:00'), $ts($mon, '12:00'), $ts($mon, '13:00'), $ts($mon, '16:00')], $ctx());
check('4 punches: worked', $r['worked'], 420);
check('4 punches: no odd flag', $r['anomalies'], []);
check('3 punches: odd flag', C::compute($mon, $day, [$ts($mon, '08:00'), $ts($mon, '12:00'), $ts($mon, '16:00')], $ctx())['anomalies'], ['odd_punches']);

// 7. one punch: pending while the day is open, incomplete afterwards
$open = $ctx(['now' => $ts($mon, '10:00')]);
check('single, day open: pending', C::compute($mon, $day, [$ts($mon, '08:00')], $open)['status'], 'pending');
$r = C::compute($mon, $day, [$ts($mon, '08:00')], $ctx());
check('single, day over: incomplete', $r['status'], 'incomplete');
check('single: flag', $r['anomalies'], ['missing_punch']);
check('single: late still counted', C::compute($mon, $day, [$ts($mon, '09:00')], $ctx())['late'], 60);

// 8. absence
check('no punch, day open: pending', C::compute($mon, $day, [], $open)['status'], 'pending');
check('no punch, same day just after shift: still pending', C::compute($mon, $day, [], $ctx(['now' => $ts($mon, '17:00')]))['status'], 'pending');
check('no punch, window over: absent', C::compute($mon, $day, [], $ctx())['status'], 'absent');

// 9. off days, holidays, leave
check('friday no punch: off', C::compute($fri, $day, [], $ctx())['status'], 'off');
check('holiday no punch', C::compute($mon, $day, [], $ctx(['holiday' => 'Nouvel an']))['status'], 'holiday');
check('leave no punch', C::compute($mon, $day, [], $ctx(['leave' => true]))['status'], 'leave');
check('holiday beats leave', C::compute($mon, $day, [], $ctx(['holiday' => 'x', 'leave' => true]))['status'], 'holiday');
$r = C::compute($mon, $day, [$ts($mon, '08:00'), $ts($mon, '16:00')], $ctx(['leave' => true]));
check('punch on leave: present + flag', [$r['status'], $r['anomalies']], ['present', ['punch_on_leave']]);
$r = C::compute($fri, $day, [$ts($fri, '09:00'), $ts($fri, '13:00')], $ctx());
check('worked on day off: present', $r['status'], 'present');
check('worked on day off: all overtime', [$r['worked'], $r['overtime'], $r['late']], [240, 240, 0]);
check('worked on day off: flag', $r['anomalies'], ['off_day_work']);
$r = C::compute($mon, $day, [$ts($mon, '09:00'), $ts($mon, '12:00')], $ctx(['holiday' => 'Fete']));
check('worked on holiday: flag', $r['anomalies'], ['holiday_work']);
check('forced day off (schedule)', C::compute($mon, $day, [], $ctx(['forced_off' => true]))['status'], 'off');

// 10. no shift assigned
check('no shift, no punch: off', C::compute($mon, null, [], $ctx())['status'], 'off');
$r = C::compute($mon, null, [$ts($mon, '09:00'), $ts($mon, '17:30')], $ctx());
check('no shift, two punches: present, no late', [$r['status'], $r['worked'], $r['late']], ['present', 510, 0]);

// 11. night shift crosses midnight
[$s, $e] = C::bounds($mon, $night);
check('night: ends next day', date('Y-m-d H:i', $e), '2026-11-10 06:00');
$r = C::compute($mon, $night, [$ts($mon, '21:58'), $ts('2026-11-10', '06:03')], $ctx());
check('night: present, worked 8h05 - 1h', [$r['status'], $r['worked'], $r['late'], $r['early']], ['present', 425, 0, 0]);
[$ws, $we] = C::window($mon, $night, 180, 360);
check('night window start', date('Y-m-d H:i', $ws), '2026-11-09 19:00');
check('night window end', date('Y-m-d H:i', $we), '2026-11-10 12:00');
[$ws, $we] = C::window($mon, $day, 180, 360);
check('day window', [date('H:i', $ws), date('H:i', $we)], ['05:00', '22:00']);
[$ws, $we] = C::window($mon, null, 180, 360);
check('no-shift window is the calendar day', [date('H:i', $ws), date('H:i', $we)], ['00:00', '23:59']);

// 12. workdays parsing
check('workday monday', C::isWorkday($mon, $day), true);
check('workday friday', C::isWorkday($fri, $day), false);
check('workday saturday', C::isWorkday('2026-11-14', $day), false);
check('workday sunday', C::isWorkday('2026-11-15', $day), true);
check('workday with no shift', C::isWorkday($mon, null), false);

echo "\n" . ($total - $fails) . " / $total checks passed\n";
exit($fails === 0 ? 0 : 1);
