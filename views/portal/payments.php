<?php /** @var array $rows */ ?>
<div class="page-head"><div class="grow"><h1><?= e(t('portal.payments')) ?></h1><p><?= e(t('portal.payments_intro')) ?></p></div></div>
<div class="card"><div class="table-wrap">
<?php if (!$rows) : ?><div class="empty"><?= e(t('portal.no_payments')) ?></div><?php else : ?>
<table class="table">
  <thead><tr><th><?= e(t('payroll.period')) ?></th><th class="right"><?= e(t('payroll.net')) ?></th><th><?= e(t('payroll.status')) ?></th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $p) : ?>
    <tr>
      <td class="num"><b><?= e($p['period']) ?></b></td>
      <td class="right num"><?= e(money($p['net_amount'])) ?></td>
      <td><?php if ($p['status'] === 'paid') : ?><?= badge('ok', t('payroll.paid')) ?><br><small class="muted num"><?= e(fmt_date($p['paid_at'])) ?> · <?= e(t('payroll.method.' . ($p['method'] ?: 'cash'))) ?></small>
          <?php else : ?><?= badge($p['due_date'] < date('Y-m-d') ? 'bad' : 'warn', t($p['due_date'] < date('Y-m-d') ? 'payroll.overdue' : 'payroll.due')) ?><?php endif; ?></td>
      <td class="actions"><?php if ($p['status'] === 'paid') : ?><a class="btn sm" href="<?= e(url('me/statement?id=' . (int) $p['id'])) ?>" target="_blank" rel="noopener"><?= icon('print') ?> <?= e(t('payroll.statement')) ?></a><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
</div></div>
