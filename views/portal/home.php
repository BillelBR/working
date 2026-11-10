<?php /** @var array $me @var ?array $day @var array $month @var array $punches @var array $balance @var int $pending @var ?array $nextLeave @var ?array $lastPaid */
$status = $day['status'] ?? null;
$arrived = $day && $day['first_in'];
?>
<div class="portal-hello">
  <h1><?= e(t('portal.hello', ['name' => $me['first_name']])) ?></h1>
  <p class="muted"><?= e(weekday_name((int) date('w'))) ?> <span class="num"><?= e(fmt_date(date('Y-m-d'))) ?></span> · <span class="num">#<?= e($me['code']) ?></span></p>
</div>

<div class="grid cols-2" style="margin-bottom:16px">
  <section class="card card-pad stack">
    <h2><?= icon('clock') ?> <?= e(t('portal.today')) ?></h2>
    <div class="row" style="gap:12px">
      <?php if ($arrived && $status === 'pending') : ?><?= badge('ok', t('status.present')) ?>
      <?php elseif ($status === 'pending') : ?><?= badge('', t('portal.not_arrived')) ?>
      <?php elseif ($status) : ?><?= status_badge($status) ?>
      <?php else : ?><?= badge('', t('portal.no_data')) ?><?php endif; ?>
      <?php if ($day && (int) $day['late_minutes'] > 0) : ?><?= badge('warn', t('portal.late_by', ['m' => fmt_min((int) $day['late_minutes'])])) ?><?php endif; ?>
      <?php if ($day && $day['shift_name']) : ?><small class="muted num"><?= e(substr($day['start_time'], 0, 5) . '-' . substr($day['end_time'], 0, 5)) ?></small><?php endif; ?>
    </div>
    <?php if ($punches) : ?>
      <ul class="feed" style="margin:0 -18px"><?php foreach ($punches as $p) : ?><li><span class="time num"><?= e(fmt_time($p['punched_at'])) ?></span><span class="badge"><?= e(t('method.' . $p['method'])) ?></span></li><?php endforeach; ?></ul>
    <?php else : ?><p class="muted" style="margin:0"><?= e(t('portal.no_punch_today')) ?></p><?php endif; ?>
    <a class="btn" href="<?= e(url('clock')) ?>"><?= icon('clock') ?> <?= e(t('portal.go_clock')) ?></a>
  </section>

  <section class="card card-pad stack">
    <h2><?= icon('sun') ?> <?= e(t('portal.leave_balance')) ?></h2>
    <div class="row" style="align-items:baseline;gap:8px"><span class="big-num num"><?= (int) $balance['left'] ?></span><span class="muted"><?= e(t('portal.days_left_of', ['n' => $balance['allowance']])) ?></span></div>
    <div class="progress" role="progressbar" aria-valuenow="<?= (int) $balance['used'] ?>" aria-valuemin="0" aria-valuemax="<?= (int) $balance['allowance'] ?>"><i style="width:<?= $balance['allowance'] > 0 ? min(100, (int) round($balance['used'] * 100 / $balance['allowance'])) : 0 ?>%"></i></div>
    <small class="muted"><?= e(t('portal.balance_detail', ['used' => $balance['used'], 'pending' => $balance['pending']])) ?></small>
    <?php if ($nextLeave) : ?><small><?= badge('info', t('portal.next_leave')) ?> <span class="num"><?= e(fmt_date($nextLeave['start_date'])) ?>  –  <?= e(fmt_date($nextLeave["end_date"])) ?></span></small><?php endif; ?>
    <?php if ($pending > 0) : ?><a class="alert-chip" href="<?= e(url('me/leaves')) ?>"><?= icon('alert') ?> <?= e(t('portal.pending_n', ['n' => $pending])) ?></a><?php endif; ?>
    <a class="btn primary" href="<?= e(url('me/leaves')) ?>"><?= icon('plus') ?> <?= e(t('portal.ask_leave')) ?></a>
  </section>
</div>

<div class="grid stats" style="margin-bottom:16px">
  <div class="card stat ok"><span class="label"><?= e(t('reports.present')) ?></span><span class="value"><?= (int) $month['present'] ?></span><span class="sub"><?= e(t('employees.this_month')) ?></span></div>
  <div class="card stat bad"><span class="label"><?= e(t('reports.absent')) ?></span><span class="value"><?= (int) $month['absent'] ?></span></div>
  <div class="card stat warn"><span class="label"><?= e(t('reports.late_days')) ?></span><span class="value"><?= (int) $month['late_days'] ?></span><span class="sub"><?= e(fmt_min((int) $month['late_min'])) ?></span></div>
  <div class="card stat info"><span class="label"><?= e(t('reports.overtime_min')) ?></span><span class="value num"><?= e(hours((int) $month['overtime'])) ?>h</span></div>
</div>

<?php if ($lastPaid) : ?>
<section class="card card-pad row" style="justify-content:space-between">
  <span><?= icon('wallet') ?> <?= e(t('portal.last_paid', ['period' => $lastPaid['period']])) ?> · <b class="num"><?= e(money($lastPaid['net_amount'])) ?></b> <small class="muted num"><?= e(fmt_date($lastPaid['paid_at'])) ?></small></span>
  <a class="btn sm" href="<?= e(url('me/statement?id=' . (int) $lastPaid['id'])) ?>" target="_blank" rel="noopener"><?= icon('print') ?> <?= e(t('payroll.statement')) ?></a>
</section>
<?php endif; ?>
