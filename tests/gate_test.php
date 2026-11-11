<?php
declare(strict_types=1);

// php tests/gate_test.php : who the entrance camera names (pure functions, no database).

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Services\GateService;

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

/** a face template: 128 numbers around a centre */
function face(float $seed, float $noise = 0.0): array
{
    mt_srand((int) ($seed * 1000));
    $v = [];
    for ($i = 0; $i < 128; $i++) {
        $v[] = (mt_rand(-1000, 1000) / 1000) * 0.088;           // length ~ 1 like a real descriptor
    }
    if ($noise > 0) {
        mt_srand((int) ($noise * 100000) + 7);
        foreach ($v as $i => $x) {
            $v[$i] = $x + (mt_rand(-1000, 1000) / 1000) * $noise;
        }
    }
    return $v;
}
$tpl = static fn (array ...$list): array => array_map(static fn (array $v): array => ['side' => null, 'vec' => $v], $list);

$alice = face(1.0);
$bob = face(2.0);
$carol = face(3.0);
$templates = [10 => $tpl($alice, face(1.0, 0.01)), 20 => $tpl($bob), 30 => $tpl($carol)];

// ---- faces
$m = GateService::match('face', face(1.0, 0.012), $templates, 0.45);
check('face: alice with a little noise is alice', $m['emp'], 10);
$m = GateService::match('face', face(2.0, 0.012), $templates, 0.45);
check('face: bob is bob', $m['emp'], 20);
$m = GateService::match('face', face(9.0), $templates, 0.45);
check('face: a stranger is nobody', $m['emp'], null);
$m = GateService::match('face', face(1.0, 0.012), $templates, 0.001);
check('face: too strict a limit names nobody', $m['emp'], null);
// two look-alikes: the probe sits between two people -> nobody (never a guess)
$mid = [];
foreach ($alice as $i => $x) {
    $mid[] = ($x + $bob[$i]) / 2;
}
$m = GateService::match('face', $mid, [10 => $tpl($alice), 20 => $tpl($bob)], 5.0);
check('face: halfway between two people is nobody', $m['emp'], null);
check('face: no templates at all is nobody', GateService::match('face', $alice, [], 0.45)['emp'], null);
$r = GateService::rank('face', $alice, $templates);
check('rank: best is alice', $r['emp'], 10);
check('rank: second best is farther', $r['second'] > $r['dist'], true);
// the closest of several templates counts
$m = GateService::match('face', face(1.0, 0.02), [10 => $tpl(face(5.0), face(1.0, 0.02))], 0.45);
check('face: judged by the closest template', $m['emp'], 10);

// ---- hands (proportions)
$hand = static function (float $seed, float $noise = 0.0): array {
    mt_srand((int) ($seed * 1000));
    $v = [];
    for ($i = 0; $i < 24; $i++) {
        $v[] = 0.3 + mt_rand(0, 1000) / 1000;
    }
    if ($noise > 0) {
        mt_srand((int) ($noise * 100000) + 3);
        foreach ($v as $i => $x) {
            $v[$i] = $x * (1 + (mt_rand(-1000, 1000) / 1000) * $noise);
        }
    }
    return $v;
};
$h = [1 => [['side' => 'right', 'vec' => $hand(1.0)]], 2 => [['side' => 'right', 'vec' => $hand(2.0)]], 3 => [['side' => 'left', 'vec' => $hand(3.0)]]];
check('hand: same hand, small noise', GateService::match('hand', $hand(1.0, 0.01), $h, 0.035, 'right')['emp'], 1);
check('hand: other hand', GateService::match('hand', $hand(2.0, 0.01), $h, 0.035, 'right')['emp'], 2);
check('hand: unknown hand', GateService::match('hand', $hand(7.0), $h, 0.035, 'right')['emp'], null);
check('hand: wrong side is not compared', GateService::match('hand', $hand(3.0, 0.005), $h, 0.035, 'right')['emp'], null);
check('hand: right side compared with left templates when side is left', GateService::match('hand', $hand(3.0, 0.005), $h, 0.035, 'left')['emp'], 3);

// ---- what a browser may send
check('vector: right length', GateService::cleanVector(array_fill(0, 128, 0.1), 128, 5.0) !== null, true);
check('vector: wrong length', GateService::cleanVector(array_fill(0, 127, 0.1), 128, 5.0), null);
check('vector: text refused', GateService::cleanVector(array_fill(0, 128, 'abc'), 128, 5.0), null);
check('vector: huge number refused', GateService::cleanVector(array_merge([99.0], array_fill(0, 127, 0.1)), 128, 5.0), null);
check('vector: not a list', GateService::cleanVector('x', 128, 5.0), null);
check('vector: numeric strings accepted', GateService::cleanVector(array_fill(0, 24, '0.5'), 24, 20.0) !== null, true);
check('vector: NaN refused', GateService::cleanVector(array_merge([NAN], array_fill(0, 23, 0.5)), 24, 20.0), null);

// ---- badge text format
check('badge: a random QR text is not a badge', preg_match('/^WKB1\.([A-Za-z0-9_-]{1,30})\.(\d{1,9})\.([A-Za-z0-9_-]{12})$/', 'https://example.com'), 0);
check('badge: the shape is accepted', preg_match('/^WKB1\.([A-Za-z0-9_-]{1,30})\.(\d{1,9})\.([A-Za-z0-9_-]{12})$/', 'WKB1.12.1.abcDEF123-_x'), 1);

echo $fails === 0 ? "gate_test: all $total checks passed\n" : "gate_test: $fails of $total checks FAILED\n";
exit($fails === 0 ? 0 : 1);
