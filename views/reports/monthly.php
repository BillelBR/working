<?php /** @var string $month @var int $dep @var array $data @var array $departments @var string $prev @var string $next */ ?>
<div class="page-head">
  <div class="grow"><h1><?= e(t('nav.reports')) ?></h1><p><?= e(t('reports.intro')) ?></p></div>
  <a class="btn icon-only" href="<?= e(url('reports?month=' . $prev . ($dep ? '&dep=' . $dep : ''))) ?>" aria-label="<?= e(t('common.previous')) ?>"><?= icon('chev-left', 'flip') ?></a>
  <b class="num"><?= e($month) ?></b>
  <a class="btn icon-only" href="<?= e(url('reports?month=' . $next . ($dep ? '&dep=' . $dep : ''))) ?>" aria-label="<?= e(t('common.next')) ?>"><?= icon('chev-right', 'flip') ?></a>
  <form method="get" action="<?= e(url('reports')) ?>"><input type="hidden" name="month" value="<?= e($month) ?>">
    <select class="input" name="dep" data-autosubmit style="width:auto" aria-label="<?= e(t('employees.department')) ?>"><option value="0"><?= e(t('employees.department')) ?>: <?= e(t('common.all')) ?></option><?php foreach ($departments as $d) : ?><option value="<?= (int) $d['id'] ?>"<?= sel($dep, $d['id']) ?>><?= e($d['name']) ?></option><?php endforeach; ?></select></form>
  <a class="btn" href="<?= e(url('reports/export?month=' . $month . ($dep ? '&dep=' . $dep : ''))) ?>"><?= icon('sheet') ?> <?= e(t('reports.export')) ?></a>
  <a class="btn ghost" href="<?= e(url('reports/export?fmt=csv&month=' . $month . ($dep ? '&dep=' . $dep : ''))) ?>"><?= icon('download') ?> CSV</a>
  <button type="button" class="btn" data-print><?= icon('print') ?> <?= e(t('common.print')) ?></button>
</div>

<div class="legend" style="margin-bottom:12px;flex-wrap:wrap">
  <span><b style="color:var(--ok)">P</b> <?= e(t('status.present')) ?></span><span><b style="color:var(--warn)">L</b> <?= e(t('status.late')) ?></span><span><b style="color:var(--bad)">A</b> <?= e(t('status.absent')) ?></span>
  <span><b style="color:var(--info)">V</b> <?= e(t('status.leave')) ?></span><span><b style="color:var(--primary)">H</b> <?= e(t('status.holiday')) ?></span><span><b style="color:var(--warn)">I</b> <?= e(t('status.incomplete')) ?></span><span><b>-</b> <?= e(t('status.off')) ?></span>
</div>

<div class="card"><div class="table-wrap">
<?php if (!$data['rows']) : ?><div class="empty"><?= e(t('reports.none')) ?></div><?php else : ?>
<table class="table sheet">
  <thead><tr>
    <th><?= e(t('employees.name')) ?></th>
    <?php foreach ($data['days'] as $d) : ?><th class="<?= in_array($d['w'], [5, 6], true) ? 'wk' : '' ?>" title="<?= e(weekday_name($d['w'])) ?>"><span class="num"><?= (int) $d['n'] ?></span></th><?php endforeach; ?>
    <th title="<?= e(t('reports.present')) ?>">P</th><th title="<?= e(t('reports.absent')) ?>">A</th><th title="<?= e(t('reports.late_days')) ?>">L</th><th title="<?= e(t('reports.late_min')) ?>"><?= e(t('reports.late_short')) ?></th><th title="<?= e(t('reports.overtime_min')) ?>"><?= e(t('reports.ot_short')) ?></th><th title="<?= e(t('reports.worked_min')) ?>"><?= e(t('reports.hours_short')) ?></th>
  </tr></thead>
  <tbody>
  <?php foreach ($data['rows'] as $r) : ?>
    <tr>
      <td class="nowrap"><a href="<?= e(url('employees/view?id=' . (int) $r['emp']['id'])) ?>"><?= e(person_name($r['emp'])) ?></a> <small class="muted num">#<?= e($r['emp']['code']) ?></small></td>
      <?php foreach ($r['cells'] as $i => $c) : ?><td class="<?= in_array($data['days'][$i]['w'], [5, 6], true) ? 'wk ' : '' ?>c-<?= e($c === '' ? 'x' : $c) ?>"><?= e($c) ?></td><?php endforeach; ?>
      <td class="num"><b><?= (int) $r['t']['present'] ?></b></td><td class="num"><?= (int) $r['t']['absent'] ?></td><td class="num"><?= (int) $r['t']['late_days'] ?></td>
      <td class="num"><?= (int) $r['t']['late_min'] ?></td><td class="num"><?= (int) $r['t']['overtime'] ?></td><td class="num"><?= e(hours((int) $r['t']['worked'])) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
</div></div>
