<?php /** @var array $stats @var array $recent @var array $week @var array $alerts */
$max = max(1, ...array_map(static fn (array $d): int => $d['present'] + $d['absent'], $week));
$pct = $stats['expected'] > 0 ? (int) round($stats['arrived'] * 100 / $stats['expected']) : 0;
?>
<div class="page-head" data-live="<?= e(url('api/live')) ?>">
  <div class="grow">
    <h1><?= e(t('dashboard.title')) ?></h1>
    <p><?= e(t('dashboard.today', ['date' => fmt_date(date('Y-m-d')), 'weekday' => weekday_name((int) date('w'))])) ?> · <span class="num" data-stamp><?= e(date('H:i:s')) ?></span></p>
  </div>
  <a class="btn" href="<?= e(url('me/login')) ?>" target="_blank" rel="noopener"><?= icon('user') ?> <?= e(t('dashboard.open_portal')) ?></a>
  <a class="btn" href="<?= e(url('clock')) ?>" target="_blank" rel="noopener"><?= icon('clock') ?> <?= e(t('dashboard.open_clock')) ?></a>
  <a class="btn primary" href="<?= e(url('employees/edit')) ?>"><?= icon('plus') ?> <?= e(t('employees.new')) ?></a>
</div>

<?php
$chips = [];
if ($alerts['leaveRequests'] > 0) { $chips[] = ['bad', 'leaves', t('alerts.leave_requests', ['n' => $alerts['leaveRequests']])]; }
if ($alerts['blocked'] > 0) { $chips[] = ['bad', 'gate/log?r=blocked', t('alerts.blocked', ['n' => $alerts['blocked']])]; }
if ($alerts['overdue'] > 0) { $chips[] = ['bad', 'payroll', t('alerts.overdue', ['n' => $alerts['overdue']])]; }
if ($alerts['dueToday'] > 0) { $chips[] = ['warn', 'payroll', t('alerts.due_today', ['n' => $alerts['dueToday']])]; }
if ($alerts['pending'] > 0) { $chips[] = ['bad', 'devices', t('alerts.pending_devices', ['n' => $alerts['pending']])]; }
if ($alerts['offline'] > 0) { $chips[] = ['warn', 'devices', t('alerts.offline', ['n' => $alerts['offline']])]; }
if ($alerts['unmatched'] > 0) { $chips[] = ['warn', 'punches?src=unmatched&from=' . date('Y-m-d', strtotime('-30 days')), t('alerts.unmatched', ['n' => $alerts['unmatched']])]; }
if ($alerts['missing'] > 0) { $chips[] = ['warn', 'attendance?f=incomplete', t('alerts.missing', ['n' => $alerts['missing']])]; }
if ($alerts['noShift'] > 0) { $chips[] = ['warn', 'employees', t('alerts.no_shift', ['n' => $alerts['noShift']])]; }
?>
<?php if ($chips) : ?>
<div class="alerts">
  <?php foreach ($chips as [$kind, $to, $text]) : ?>
    <a class="alert-chip <?= $kind === 'bad' ? 'bad' : '' ?>" href="<?= e(url($to)) ?>"><?= icon('alert') ?> <?= e($text) ?></a>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="grid stats" style="margin-bottom:16px">
  <a class="card stat ok" href="<?= e(url('attendance?f=present')) ?>"><span class="label"><?= icon('check') ?> <?= e(t('dashboard.arrived')) ?></span><span class="value" data-stat="arrived"><?= (int) $stats['arrived'] ?></span><span class="sub"><?= e(t('dashboard.of_expected', ['n' => $stats['expected']])) ?></span></a>
  <a class="card stat info" href="<?= e(url('attendance')) ?>"><span class="label"><?= icon('users') ?> <?= e(t('dashboard.inside')) ?></span><span class="value" data-stat="inside"><?= (int) $stats['inside'] ?></span><span class="sub"><?= e(t('dashboard.left_n', ['n' => $stats['left']])) ?></span></a>
  <a class="card stat warn" href="<?= e(url('attendance?f=late')) ?>"><span class="label"><?= icon('clock') ?> <?= e(t('dashboard.late')) ?></span><span class="value" data-stat="late"><?= (int) $stats['late'] ?></span><span class="sub"><?= e(t('dashboard.today_only')) ?></span></a>
  <a class="card stat bad" href="<?= e(url('attendance?f=absent')) ?>"><span class="label"><?= icon('x') ?> <?= e(t('dashboard.absent')) ?></span><span class="value" data-stat="absent"><?= (int) $stats['absent'] ?></span><span class="sub"><?= e(t('dashboard.not_yet', ['n' => $stats['not_yet']])) ?></span></a>
  <a class="card stat" href="<?= e(url('attendance?f=leave')) ?>"><span class="label"><?= icon('sun') ?> <?= e(t('dashboard.on_leave')) ?></span><span class="value" data-stat="leave"><?= (int) $stats['leave'] ?></span><span class="sub"><?= e(t('dashboard.employees_n', ['n' => $stats['active']])) ?></span></a>
</div>

<div class="grid cols-2">
  <section class="card">
    <div class="card-head"><h2><?= e(t('dashboard.latest')) ?></h2><a class="btn sm" href="<?= e(url('punches')) ?>"><?= e(t('dashboard.all_punches')) ?></a></div>
    <?php if (!$recent) : ?>
      <div class="empty"><?= e(t('dashboard.no_punches')) ?></div>
      <ul class="feed" data-feed></ul>
    <?php else : ?>
      <ul class="feed" data-feed>
        <?php foreach ($recent as $r) : ?>
          <li>
            <span class="time num"><?= e(fmt_time($r['punched_at'])) ?></span>
            <span style="flex:1" class="<?= $r['first_name'] === null ? 'muted' : '' ?>"><?= e($r['first_name'] !== null ? person_name($r) : '#' . $r['device_user_id']) ?></span>
            <span class="badge"><?= e(t('method.' . $r['method'])) ?> · <?= e(punch_source($r)) ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <section class="card">
    <div class="card-head"><h2><?= e(t('dashboard.week')) ?></h2>
      <span class="legend"><span><i style="background:var(--primary)"></i><?= e(t('dashboard.present')) ?></span><span><i style="background:var(--bad)"></i><?= e(t('dashboard.absent')) ?></span></span></div>
    <div class="card-pad">
      <div class="bars" role="img" aria-label="<?= e(t('dashboard.week')) ?>">
        <?php foreach ($week as $d) : ?>
          <div class="col" title="<?= e(fmt_date($d['date'])) ?>: <?= (int) $d['present'] ?> / <?= (int) $d['absent'] ?>">
            <span class="num" style="font-size:.78rem;font-weight:600"><?= (int) $d['present'] ?></span>
            <div class="stackbar">
              <div class="seg-absent" style="height:<?= (int) round($d['absent'] * 100 / $max) ?>%"></div>
              <div class="seg-present" style="height:<?= (int) round($d['present'] * 100 / $max) ?>%"></div>
            </div>
            <span class="lbl"><?= e(mb_substr(weekday_name((int) date('w', strtotime($d['date']))), 0, 3)) ?> <span class="num"><?= e(date('d', strtotime($d['date']))) ?></span></span>
          </div>
        <?php endforeach; ?>
      </div>
      <div style="margin-top:16px">
        <div class="row" style="justify-content:space-between"><span class="muted"><?= e(t('dashboard.attendance_rate')) ?></span><b class="num"><?= $pct ?>%</b></div>
        <div class="progress" role="progressbar" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100"><i style="width:<?= $pct ?>%"></i></div>
      </div>
    </div>
  </section>
</div>
