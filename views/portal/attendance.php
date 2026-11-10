<?php /** @var string $month @var array $days @var array $sum @var string $prev @var ?string $next */ ?>
<div class="page-head">
  <div class="grow"><h1><?= e(t('portal.attendance')) ?></h1></div>
  <a class="btn icon-only" href="<?= e(url('me/attendance?month=' . $prev)) ?>" aria-label="<?= e(t('common.previous')) ?>"><?= icon('chev-left', 'flip') ?></a>
  <b class="num"><?= e($month) ?></b>
  <?php if ($next) : ?><a class="btn icon-only" href="<?= e(url('me/attendance?month=' . $next)) ?>" aria-label="<?= e(t('common.next')) ?>"><?= icon('chev-right', 'flip') ?></a><?php else : ?><span class="btn icon-only" style="visibility:hidden"></span><?php endif; ?>
</div>
<div class="grid stats" style="margin-bottom:16px">
  <div class="card stat ok"><span class="label"><?= e(t('reports.present')) ?></span><span class="value"><?= (int) $sum['present'] ?></span></div>
  <div class="card stat bad"><span class="label"><?= e(t('reports.absent')) ?></span><span class="value"><?= (int) $sum['absent'] ?></span></div>
  <div class="card stat info"><span class="label"><?= e(t('reports.leave')) ?></span><span class="value"><?= (int) $sum['leave'] ?></span></div>
  <div class="card stat warn"><span class="label"><?= e(t('reports.late_days')) ?></span><span class="value"><?= (int) $sum['late_days'] ?></span><span class="sub"><?= e(fmt_min((int) $sum['late_min'])) ?></span></div>
  <div class="card stat"><span class="label"><?= e(t('reports.worked_min')) ?></span><span class="value num"><?= e(hours((int) $sum['worked'])) ?>h</span></div>
</div>
<div class="card"><div class="table-wrap">
<?php if (!$days) : ?><div class="empty"><?= e(t('common.nothing')) ?></div><?php else : ?>
<table class="table">
  <thead><tr><th><?= e(t('common.date')) ?></th><th><?= e(t('attendance.status')) ?></th><th><?= e(t('attendance.in')) ?></th><th><?= e(t('attendance.out')) ?></th><th><?= e(t('attendance.worked')) ?></th><th><?= e(t('attendance.late')) ?></th><th><?= e(t('attendance.overtime')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($days as $d) : ?>
    <tr>
      <td class="nowrap"><span class="num"><?= e(fmt_date($d['work_date'])) ?></span> <small class="muted"><?= e(weekday_name((int) date('w', strtotime($d['work_date'])))) ?></small></td>
      <td><?php if ($d['status'] === 'pending' && $d['first_in']) : ?><?= badge('ok', t('status.present')) ?><?php else : ?><?= status_badge($d['status']) ?><?php endif; ?> <?= anomaly_badges($d['anomalies']) ?></td>
      <td class="num"><?= e(fmt_time($d['first_in'])) ?></td><td class="num"><?= e(fmt_time($d['last_out'])) ?></td>
      <td class="num"><?= $d['worked_minutes'] > 0 ? e(fmt_min((int) $d['worked_minutes'])) : '' ?></td>
      <td class="num"><?= $d['late_minutes'] > 0 ? '<span class="badge warn">' . e(fmt_min((int) $d['late_minutes'])) . '</span>' : '' ?></td>
      <td class="num"><?= $d['overtime_minutes'] > 0 ? e(fmt_min((int) $d['overtime_minutes'])) : '' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
</div></div>
<p class="muted" style="margin-top:12px"><small><?= icon('info') ?> <?= e(t('portal.attendance_hint')) ?></small></p>
