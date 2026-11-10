<?php /** @var array $rows @var array $hints @var string $company */
use App\Core\Auth;
?>
<div class="toolbar-print no-print">
  <button type="button" class="btn primary" data-print><?= icon('print') ?> <?= e(t('common.print')) ?></button>
  <a class="btn" href="<?= e($backUrl ?? url('payroll?period=' . $rows[0]['period'])) ?>"><?= e(t('common.back')) ?></a>
</div>
<?php foreach ($rows as $r) : $h = $hints[(int) $r['id']] ?? ['absent' => 0, 'late' => 0, 'overtime' => 0, 'present' => 0]; ?>
<article class="statement">
  <div class="st-head">
    <div><h1><?= e($company) ?></h1><div><?= e(t('payroll.statement')) ?></div></div>
    <div style="text-align:end"><div class="num"><b><?= e($r['statement_no']) ?></b></div><div><?= e(t('payroll.period')) ?>: <span class="num"><?= e($r['period']) ?></span></div></div>
  </div>
  <div class="meta">
    <div><?= e(t('employees.name')) ?>: <b><?= e(person_name($r)) ?></b></div>
    <div><?= e(t('employees.code')) ?>: <b class="num"><?= e($r['code']) ?></b></div>
    <div><?= e(t('employees.position')) ?>: <?= e($r['position'] ?? '') ?: '-' ?></div>
    <div><?= e(t('employees.department')) ?>: <?= e($r['dept'] ?? '') ?: '-' ?></div>
    <div><?= e(t('employees.national_id')) ?>: <span class="num"><?= e($r['national_id'] ?? '') ?: '-' ?></span></div>
    <div><?= e(t('employees.hire_date')) ?>: <span class="num"><?= e(fmt_date($r['hire_date'])) ?: '-' ?></span></div>
  </div>
  <table>
    <tbody>
      <tr><th><?= e(t('payroll.base')) ?></th><td class="num" style="text-align:end"><?= e(money($r['base_amount'])) ?></td></tr>
      <?php if ((float) $r['additions'] > 0) : ?><tr><th><?= e(t('payroll.additions')) ?></th><td class="num" style="text-align:end">+ <?= e(money($r['additions'])) ?></td></tr><?php endif; ?>
      <?php if ((float) $r['deductions'] > 0) : ?><tr><th><?= e(t('payroll.deductions')) ?></th><td class="num" style="text-align:end">− <?= e(money($r['deductions'])) ?></td></tr><?php endif; ?>
      <tr class="total"><td><?= e(t('payroll.net')) ?></td><td class="num" style="text-align:end"><?= e(money($r['net_amount'])) ?></td></tr>
    </tbody>
  </table>
  <?php if ($r['note']) : ?><p><b><?= e(t('payroll.note')) ?>:</b> <?= e($r['note']) ?></p><?php endif; ?>
  <div class="meta">
    <div><?= e(t('payroll.paid_on')) ?>: <b class="num"><?= e(fmt_date($r['paid_at'])) ?></b></div>
    <div><?= e(t('payroll.method')) ?>: <b><?= e(t('payroll.method.' . ($r['method'] ?: 'cash'))) ?></b></div>
    <div><?= e(t('payroll.attendance_month')) ?>: <span class="num"><?= (int) $h['present'] ?> / <?= (int) $h['absent'] ?> / <?= e(fmt_min($h['late'])) ?></span></div>
    <div><?= e(t('payroll.paid_by')) ?>: <?= e($r['paid_by_name'] ?? '') ?: '-' ?></div>
  </div>
  <div class="sign"><div><?= e(t('payroll.sign_employer')) ?></div><div><?= e(t('payroll.sign_employee')) ?></div></div>
  <p style="text-align:center;font-size:.75rem;color:#777;margin-top:24px"><?= e(t('payroll.printed', ['date' => date('d/m/Y H:i')])) ?></p>
</article>
<?php endforeach; ?>
