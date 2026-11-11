<?php
declare(strict_types=1);

// php bin/check-lang.php : the three languages have the same keys, and every key used in the code exists.

$root = dirname(__DIR__);
$langs = ['en', 'fr', 'ar'];
$texts = [];
foreach ($langs as $l) {
    $texts[$l] = require $root . '/lang/' . $l . '.php';
}
$bad = 0;
foreach ($langs as $l) {
    foreach (['en', 'fr', 'ar'] as $other) {
        if ($l === $other) {
            continue;
        }
        foreach (array_diff_key($texts[$l], $texts[$other]) as $k => $_) {
            echo "key '$k' is in $l.php but missing in $other.php\n";
            $bad++;
        }
    }
}
// placeholders must be the same in every language
foreach ($texts['en'] as $k => $en) {
    preg_match_all('/:([a-z]+)/', $en, $m);
    foreach (['fr', 'ar'] as $l) {
        if (!isset($texts[$l][$k])) {
            continue;
        }
        preg_match_all('/:([a-z]+)/', $texts[$l][$k], $m2);
        $a = array_unique($m[1]);
        $b = array_unique($m2[1]);
        sort($a);
        sort($b);
        if ($a !== $b) {
            echo "placeholders of '$k' differ in $l.php: " . implode(',', $a) . ' vs ' . implode(',', $b) . "\n";
            $bad++;
        }
    }
}
foreach (['fr', 'ar'] as $l) {
    foreach ($texts[$l] as $k => $v) {
        if (trim((string) $v) === '') {
            echo "empty text '$k' in $l.php\n";
            $bad++;
        }
    }
}

// keys used in the code: t('a.b') written literally, plus the families built at run time
$used = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    $p = str_replace('\\', '/', (string) $f);
    if (!str_ends_with($p, '.php') || str_contains($p, '/lang/') || str_contains($p, '/tests/') || str_contains($p, '/bin/')) {
        continue;
    }
    $src = (string) file_get_contents($p);
    preg_match_all("/\\bt\\('([a-z_0-9.]+)'/", $src, $m);
    foreach ($m[1] as $k) {
        $used[$k] = $p;
    }
    // keys inside arrays that are passed to t() later ('common.all' => ..., 'status.present')
    preg_match_all("/'((?:gate|nav|common|status|payroll|employees|punches|holiday|clock|install|import|auth|error|devices|settings|shifts|attendance|leaves|holidays|alerts|reports|dashboard|kiosk|users|account|audit)\\.[a-z_0-9.]+)'/", $src, $m2);
    foreach ($m2[1] as $k) {
        $used[$k] ??= $p;
    }
}
$families = [
    'weekday.' => range(0, 6), 'status.' => ['present', 'absent', 'leave', 'holiday', 'off', 'incomplete', 'pending', 'late'],
    'anomaly.' => ['missing_punch', 'odd_punches', 'off_day_work', 'holiday_work', 'punch_on_leave', 'very_long_day'],
    'method.' => ['finger', 'face', 'palm', 'card', 'pin', 'web', 'manual', 'import', 'other'], 'role.' => ['admin', 'hr', 'guard'],
    'leave.type.' => ['annual', 'sick', 'unpaid', 'maternity', 'other'], 'payroll.method.' => ['cash', 'bank', 'ccp', 'other'],
    'devices.proto.' => ['adms', 'zk', 'csv', 'other'],
    'clock.err_' => ['disabled', 'network', 'qr', 'geo_missing', 'geo', 'selfie', 'locked', 'credentials', 'recent', 'suspended', 'left', 'expired'],
    'install.err_' => ['done', 'dbname', 'company', 'user', 'password', 'match', 'connect', 'exists', 'failed'],
    'import.err_' => ['upload', 'empty', 'columns', 'nothing'], 'error.' => [403, 404, 419, 500],
    'gate.s_' => ['disabled', 'refused', 'net', 'wait', 'idle', 'scanning', 'show_hand', 'face_far', 'loading', 'models_fail', 'cam_denied', 'cam_none', 'cam_busy', 'cam_insecure', 'no_voice', 'start', 'start_hint', 'test_voice', 'voice_test',
        'mode_auto', 'mode_in', 'mode_out', 'camera', 'fullscreen', 'recent', 'nobody', 'qr', 'face', 'hand', 'in', 'out', 'sound', 'session_end',
        'turn_left', 'turn_right', 'look_straight', 'close_hand', 'open_hand', 'live_check', 'live_failed', 'live_ok', 'hold_still'],
    'gate.say_' => ['ok_in', 'ok_out', 'unknown', 'duplicate', 'inactive', 'suspended', 'left', 'notlive', 'disabled', 'refused'], 'gate.r_' => ['ok', 'unknown', 'duplicate', 'inactive', 'suspended', 'left', 'blocked', 'notlive'], 'gate.side_' => ['left', 'right'],
    'notif.' => ['leave_request', 'unmatched', 'device_pending', 'device_offline', 'suspension_end', 'payroll_due', 'gate_alert'],
    'month.' => range(1, 12), 'wd.s.' => range(0, 6),
    'holiday.' => ['new_year', 'yennayer', 'labour', 'independence', 'revolution'],
];
foreach ($families as $prefix => $items) {
    foreach ($items as $i) {
        $used[$prefix . $i] = 'family';
    }
}
foreach (['portal.home', 'portal.attendance', 'portal.leaves', 'portal.payments', 'portal.pin', 'portal.err_credentials', 'portal.err_suspended', 'portal.err_left', 'portal.err_expired', 'portal.err_locked', 'portal.err_disabled', 'portal.err_network',
    'leaves.err', 'leaves.err_overlap', 'leaves.err_too_old', 'leaves.err_too_long', 'leaves.err_decided', 'leaves.err_note', 'portal.cancel_done', 'leaves.approved', 'leaves.rejected', 'auth.wrong', 'auth.locked', 'payroll.updated', 'payroll.reopened', 'devices.online', 'devices.offline', 'employees.confirm_deactivate', 'employees.confirm_activate', 'employees.activate', 'employees.deactivate', 'payroll.due', 'payroll.overdue', 'payroll.to_pay', 'punches.source_import', 'punches.source_manual', 'clock.done_in', 'clock.done_out', 'access.create', 'access.msg', 'install.err_local', 'export.err_data', 'export.err_pdf'] as $k) {
    $used[$k] = 'dynamic';
}
$auditActions = ['auth.login', 'holiday.seed', 'holiday.save', 'holiday.delete', 'settings.save'];   // names written to the activity log, not texts
foreach ($used as $k => $where) {
    if (in_array($k, $auditActions, true)) {
        continue;
    }
    if (str_ends_with($k, '.') || !isset($texts['en'][$k])) {
        if (!str_ends_with($k, '.') && !isset($families[$k])) {
            echo "key '$k' is used (" . basename(dirname($where)) . '/' . basename($where) . ") but missing in en.php\n";
            $bad++;
        }
    }
}
$unused = array_diff(array_keys($texts['en']), array_keys($used));
foreach ($unused as $k) {
    echo "note: '$k' is never used\n";
}
echo $bad === 0 ? "languages OK (" . count($texts['en']) . " keys in each)\n" : "$bad problem(s)\n";
exit($bad === 0 ? 0 : 1);
