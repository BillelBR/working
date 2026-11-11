<?php /** @var string $period @var string $status @var array $rows @var array $totals @var array $upcoming @var string $dueDate @var int $overdue @var array $hints @var string $prev @var string $next */
$today = date('Y-m-d');
$isAdmin = \App\Core\Auth::is('admin');
$methods = \App\Services\PayrollService::METHODS;
?>
<div class="page-head">
  <div class="grow"><h1><?= e(t('nav.payroll')) ?></h1><p><?= e(t('payroll.intro')) ?></p></div>
  <a class="btn icon-only" href="<?= e(url('payroll?period=' . $prev)) ?>" aria-label="<?= e(t('common.previous')) ?>"><?= icon('chev-left', 'flip') ?></a>
  <b class="num"><?= e($period) ?></b>
  <a class="btn icon-only" href="<?= e(url('payroll?period=' . $next)) ?>" aria-label="<?= e(t('common.next')) ?>"><?= icon('chev-right', 'flip') ?></a>
  <?php $svPage = 'payroll'; require ROOT . '/views/partials/saved_views.php'; ?>
  <?php if ((int) $totals['n_paid'] > 0) : ?><a class="btn" href="<?= e(url('payroll/statement?period=' . $period)) ?>" target="_blank" rel="noopener"><?= icon('print') ?> <?= e(t('payroll.print_all')) ?></a><?php endif; ?>
</div>

<?php if ($overdue > 0) : ?><div class="alerts"><a class="alert-chip bad" href="<?= e(url('payroll?period=' . $period)) ?>"><?= icon('alert') ?> <?= e(t('alerts.overdue', ['n' => $overdue])) ?></a></div><?php endif; ?>

<div class="grid stats" style="margin-bottom:16px">
  <div class="card stat"><span class="label"><?= e(t('payroll.total')) ?></span><span class="value num" style="font-size:1.5rem"><?= e(money($totals['total'])) ?></span><span class="sub"><?= e(t('payroll.due_date', ['date' => fmt_date($dueDate)])) ?></span></div>
  <div class="card stat ok"><span class="label"><?= e(t('payroll.paid')) ?></span><span class="value num" style="font-size:1.5rem"><?= e(money($totals['paid'])) ?></span><span class="sub"><?= (int) $totals['n_paid'] ?> / <?= (int) $totals['n'] ?></span></div>
  <div class="card stat <?= (float) $totals['due'] > 0 ? 'warn' : '' ?>"><span class="label"><?= e(t('payroll.remaining')) ?></span><span class="value num" style="font-size:1.5rem"><?= e(money($totals['due'])) ?></span><span class="sub"><?= (int) $totals['n'] - (int) $totals['n_paid'] ?> <?= e(t('payroll.people_left')) ?></span></div>
</div>

<div class="tabs">
  <?php $pc = ['' => (int) $totals['n'], 'due' => (int) $totals['n'] - (int) $totals['n_paid'], 'paid' => (int) $totals['n_paid']];
  foreach (['' => 'common.all', 'due' => 'payroll.to_pay', 'paid' => 'payroll.paid'] as $s => $l) : ?><a href="<?= e(url('payroll?period=' . $period . ($s !== '' ? '&status=' . $s : ''))) ?>" class="<?= $status === $s ? 'on' : '' ?><?= $pc[$s] === 0 && $s !== '' ? ' zero' : '' ?>"><?= e(t($l)) ?><b class="tab-n"><?= $pc[$s] ?></b></a><?php endforeach; ?>
</div>

<div class="card"><div class="table-wrap">
<?php if (!$rows && !$upcoming) : ?><div class="empty"><?= e(t('payroll.none')) ?></div><?php else : ?>
<table class="table">
  <thead><tr><th><?= e(t('employees.name')) ?></th><th class="right"><?= e(t('payroll.base')) ?></th><th class="right"><?= e(t('payroll.additions')) ?></th><th class="right"><?= e(t('payroll.deductions')) ?></th><th class="right"><?= e(t('payroll.net')) ?></th><th><?= e(t('payroll.status')) ?></th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r) :
      $isPaid = $r['status'] === 'paid';
      $over = !$isPaid && $r['due_date'] < $today;
      $h = $hints[(int) $r['id']] ?? null;
      $fill = ['id' => (int) $r['id'], 'period' => $period, 'base_amount' => $r['base_amount'], 'additions' => $r['additions'], 'deductions' => $r['deductions'], 'note' => (string) $r['note'],
          'paid_date' => $today, 'method' => $r['method'] ?? 'cash', 'print' => true]; ?>
    <tr>
      <td><a class="person" href="<?= e(url('employees/view?id=' . (int) $r['employee_id'])) ?>"><?= avatar($r) ?><span><b><?= e(person_name($r)) ?></b><small class="muted num">#<?= e($r['code']) ?></small></span></a></td>
      <td class="right num"><?= e(money($r['base_amount'])) ?></td>
      <td class="right num"><?= (float) $r['additions'] > 0 ? '+' . e(money($r['additions'])) : '' ?></td>
      <td class="right num"><?= (float) $r['deductions'] > 0 ? '−' . e(money($r['deductions'])) : '' ?></td>
      <td class="right num"><b><?= e(money($r['net_amount'])) ?></b></td>
      <td><?php if ($isPaid) : ?><?= badge('ok', t('payroll.paid')) ?><br><small class="muted num"><?= e(fmt_date($r['paid_at'])) ?> · <?= e($r['statement_no']) ?></small>
          <?php else : ?><?= badge($over ? 'bad' : 'warn', t($over ? 'payroll.overdue' : 'payroll.due')) ?><?php endif; ?></td>
      <td class="actions">
        <?php if ($isPaid) : ?>
          <a class="btn sm" href="<?= e(url('payroll/statement?id=' . (int) $r['id'])) ?>" target="_blank" rel="noopener"><?= icon('print') ?> <?= e(t('payroll.statement')) ?></a>
          <?php if ($isAdmin) : ?><form method="post" action="<?= e(url('payroll/reopen')) ?>" style="display:inline" data-confirm="<?= e(t('payroll.confirm_reopen')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="period" value="<?= e($period) ?>"><button class="btn sm ghost" type="submit"><?= e(t('payroll.reopen')) ?></button></form><?php endif; ?>
        <?php else : ?>
          <button type="button" class="btn sm primary" data-dialog="dlg-pay" data-title="<?= e(person_name($r)) ?>" data-fill='<?= e(json_encode($fill)) ?>' data-hint='<?= e(json_encode($h)) ?>'><?= icon('check') ?> <?= e(t('payroll.mark_paid')) ?></button>
        <?php endif; ?>
      </td>
    </tr>
    <?php if ($h && !$isPaid && ($h['absent'] > 0 || $h['late'] > 0 || $h['overtime'] > 0)) : ?>
    <tr><td colspan="7" style="padding:4px 14px 10px;border-top:none"><small class="muted"><?= icon('info') ?> <?= e(t('payroll.hint', ['absent' => $h['absent'], 'late' => fmt_min($h['late']), 'overtime' => fmt_min($h['overtime'])])) ?></small></td></tr>
    <?php endif; ?>
  <?php endforeach; ?>
  <?php foreach ($upcoming as $u) : ?>
    <tr style="opacity:.7"><td><span class="person"><?= avatar($u) ?><span><b><?= e(person_name($u)) ?></b><small class="muted num">#<?= e($u['code']) ?></small></span></span></td>
      <td class="right num"><?= e(money($u['base_salary'])) ?></td><td></td><td></td><td class="right num"><?= e(money($u['base_salary'])) ?></td>
      <td colspan="2"><?= badge('', t('payroll.upcoming', ['date' => fmt_date($dueDate)])) ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
</div></div>

<dialog id="dlg-pay">
  <form method="post" action="<?= e(url('payroll/pay')) ?>">
    <?= csrf_field() ?><input type="hidden" name="id" value=""><input type="hidden" name="period" value="<?= e($period) ?>">
    <div class="dlg-head"><h2 data-dlg-title><?= e(t('payroll.mark_paid')) ?></h2><button type="button" class="btn icon-only ghost" data-close aria-label="<?= e(t('common.close')) ?>"><?= icon('x') ?></button></div>
    <div class="dlg-body stack">
      <p class="muted" style="margin:0"><?= e(t('payroll.dialog_hint')) ?></p>
      <div class="form-grid">
        <div class="field"><label for="p-base"><?= e(t('payroll.base')) ?></label><input class="input num" id="p-base" name="base_amount" inputmode="decimal" dir="ltr" required></div>
        <div class="field"><label for="p-add"><?= e(t('payroll.additions')) ?></label><input class="input num" id="p-add" name="additions" inputmode="decimal" dir="ltr"><span class="hint"><?= e(t('payroll.additions_hint')) ?></span></div>
        <div class="field"><label for="p-ded"><?= e(t('payroll.deductions')) ?></label><input class="input num" id="p-ded" name="deductions" inputmode="decimal" dir="ltr"><span class="hint"><?= e(t('payroll.deductions_hint')) ?></span></div>
        <div class="field"><label><?= e(t('payroll.net')) ?></label><div class="input num" id="p-net" style="font-weight:700;display:flex;align-items:center">0</div></div>
        <div class="field"><label for="p-method"><?= e(t('payroll.method')) ?></label><select class="input" id="p-method" name="method"><?php foreach ($methods as $m) : ?><option value="<?= e($m) ?>"><?= e(t('payroll.method.' . $m)) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="p-date"><?= e(t('payroll.paid_on')) ?></label><input class="input" id="p-date" name="paid_date" type="date" max="<?= e($today) ?>"></div>
        <div class="field wide"><label for="p-note"><?= e(t('payroll.note')) ?></label><input class="input" id="p-note" name="note" maxlength="255"></div>
        <div class="field wide"><label class="check"><input type="checkbox" name="print" value="1" checked> <?= e(t('payroll.print_after')) ?></label></div>
      </div>
    </div>
    <div class="dlg-foot">
      <button type="submit" class="btn" formaction="<?= e(url('payroll/update')) ?>"><?= e(t('payroll.save_draft')) ?></button>
      <button type="button" class="btn" data-close><?= e(t('common.cancel')) ?></button>
      <button class="btn primary" type="submit"><?= icon('check') ?> <?= e(t('payroll.confirm_paid')) ?></button>
    </div>
  </form>
</dialog>
<script src="<?= e(asset('js/payroll.js')) ?>" defer></script>
