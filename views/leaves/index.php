<?php /** @var array $rows @var array $pending @var int $year @var array $employees */
$types = \App\Services\LeaveService::TYPES;
?>
<div class="page-head">
  <div class="grow"><h1><?= e(t('nav.leaves')) ?></h1><p><?= e(t('leaves.intro')) ?></p></div>
  <a class="btn icon-only" href="<?= e(url('leaves?year=' . ($year - 1))) ?>" aria-label="<?= e(t('common.previous')) ?>"><?= icon('chev-left', 'flip') ?></a>
  <b class="num"><?= (int) $year ?></b>
  <a class="btn icon-only" href="<?= e(url('leaves?year=' . ($year + 1))) ?>" aria-label="<?= e(t('common.next')) ?>"><?= icon('chev-right', 'flip') ?></a>
  <button type="button" class="btn primary" data-dialog="dlg-leave"><?= icon('plus') ?> <?= e(t('leaves.add')) ?></button>
</div>

<?php if ($pending) : ?>
<section class="card" style="margin-bottom:16px;border-color:var(--warn)">
  <div class="card-head"><h2><?= icon('alert') ?> <?= e(t('leaves.pending_title', ['n' => count($pending)])) ?></h2></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th><?= e(t('employees.name')) ?></th><th><?= e(t('leaves.type')) ?></th><th><?= e(t('leaves.from')) ?></th><th><?= e(t('leaves.to')) ?></th><th><?= e(t('leaves.days')) ?></th><th><?= e(t('leaves.reason')) ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($pending as $l) :
        $over = $l['balance'] !== null && $l['days'] > $l['balance']['left']; ?>
      <tr>
        <td><a href="<?= e(url('employees/view?id=' . (int) $l['employee_id'])) ?>"><?= e(person_name($l)) ?></a> <small class="muted num">#<?= e($l['code']) ?></small></td>
        <td><?= badge('info', t('leave.type.' . $l['type'])) ?>
          <?php if ($l['balance'] !== null) : ?><br><small class="<?= $over ? '' : 'muted' ?>"><?= $over ? badge('bad', t('leaves.over_balance')) : '' ?> <?= e(t('leaves.balance_left', ['n' => $l['balance']['left']])) ?></small><?php endif; ?></td>
        <td class="num"><?= e(fmt_date($l['start_date'])) ?></td><td class="num"><?= e(fmt_date($l['end_date'])) ?></td><td class="num"><?= (int) $l['days'] ?></td>
        <td><small class="muted"><?= e($l['reason'] ?? '') ?></small></td>
        <td class="actions">
          <form method="post" action="<?= e(url('leaves/decide')) ?>" style="display:inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $l['id'] ?>"><input type="hidden" name="decision" value="approve"><button class="btn sm primary" type="submit"><?= icon('check') ?> <?= e(t('leaves.approve')) ?></button></form>
          <button type="button" class="btn sm danger" data-dialog="dlg-reject" data-title="<?= e(person_name($l)) ?>" data-fill='<?= e(json_encode(['id' => (int) $l['id'], 'decision' => 'reject'])) ?>'><?= icon('x') ?> <?= e(t('leaves.reject')) ?></button>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?php endif; ?>

<div class="card"><div class="table-wrap">
<?php if (!$rows) : ?><div class="empty"><?= e(t('leaves.none')) ?></div><?php else : ?>
<table class="table">
  <thead><tr><th><?= e(t('employees.name')) ?></th><th><?= e(t('leaves.type')) ?></th><th><?= e(t('leaves.from')) ?></th><th><?= e(t('leaves.to')) ?></th><th><?= e(t('leaves.days')) ?></th><th><?= e(t('leaves.status')) ?></th><th><?= e(t('leaves.reason')) ?></th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $l) : $n = \App\Services\LeaveService::days($l['start_date'], $l['end_date']); ?>
    <tr>
      <td><a href="<?= e(url('employees/view?id=' . (int) $l['employee_id'])) ?>"><?= e(person_name($l)) ?></a> <small class="muted num">#<?= e($l['code']) ?></small></td>
      <td><?= badge($l['type'] === 'sick' ? 'warn' : ($l['type'] === 'unpaid' ? 'bad' : 'info'), t('leave.type.' . $l['type'])) ?></td>
      <td class="num"><?= e(fmt_date($l['start_date'])) ?></td><td class="num"><?= e(fmt_date($l['end_date'])) ?></td><td class="num"><?= $n ?></td>
      <td><?= $l['status'] === 'rejected' ? badge('bad', t('leaves.st_rejected')) : badge('ok', t('leaves.st_approved')) ?>
        <?php if ($l['requested_by_employee']) : ?><small class="muted"><?= e(t('leaves.by_request')) ?></small><?php endif; ?></td>
      <td><small class="muted"><?= e($l['reason'] ?? '') ?><?= $l['decision_note'] ? ' · ' . e(t('leaves.decision')) . ': ' . e($l['decision_note']) : '' ?></small></td>
      <td class="actions"><form method="post" action="<?= e(url('leaves/delete')) ?>" style="display:inline" data-confirm="<?= e(t('common.confirm_delete')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $l['id'] ?>"><button class="btn sm danger" type="submit" aria-label="<?= e(t('common.delete')) ?>"><?= icon('trash') ?></button></form></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
</div></div>

<dialog id="dlg-leave">
  <form method="post" action="<?= e(url('leaves/save')) ?>">
    <?= csrf_field() ?>
    <div class="dlg-head"><h2><?= e(t('leaves.add')) ?></h2><button type="button" class="btn icon-only ghost" data-close aria-label="<?= e(t('common.close')) ?>"><?= icon('x') ?></button></div>
    <div class="dlg-body stack">
      <div class="form-grid">
        <div class="field wide"><label for="l-emp"><?= e(t('employees.name')) ?></label>
          <select class="input" id="l-emp" name="employee_id" required><?php foreach ($employees as $e) : ?><option value="<?= (int) $e['id'] ?>"><?= e(person_name($e)) ?> (#<?= e($e['code']) ?>)</option><?php endforeach; ?></select></div>
        <div class="field wide"><label for="l-type"><?= e(t('leaves.type')) ?></label>
          <select class="input" id="l-type" name="type"><?php foreach ($types as $ty) : ?><option value="<?= e($ty) ?>"><?= e(t('leave.type.' . $ty)) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="l-from"><?= e(t('leaves.from')) ?></label><input class="input" id="l-from" name="start_date" type="date" required value="<?= e(date('Y-m-d')) ?>"></div>
        <div class="field"><label for="l-to"><?= e(t('leaves.to')) ?></label><input class="input" id="l-to" name="end_date" type="date" value="<?= e(date('Y-m-d')) ?>"></div>
        <div class="field wide"><label for="l-reason"><?= e(t('leaves.reason')) ?></label><input class="input" id="l-reason" name="reason" maxlength="255"></div>
      </div>
    </div>
    <div class="dlg-foot"><button type="button" class="btn" data-close><?= e(t('common.cancel')) ?></button><button class="btn primary" type="submit"><?= icon('check') ?> <?= e(t('common.save')) ?></button></div>
  </form>
</dialog>

<dialog id="dlg-reject">
  <form method="post" action="<?= e(url('leaves/decide')) ?>">
    <?= csrf_field() ?><input type="hidden" name="id" value=""><input type="hidden" name="decision" value="reject">
    <div class="dlg-head"><h2 data-dlg-title><?= e(t('leaves.reject')) ?></h2><button type="button" class="btn icon-only ghost" data-close aria-label="<?= e(t('common.close')) ?>"><?= icon('x') ?></button></div>
    <div class="dlg-body stack">
      <p class="muted" style="margin:0"><?= e(t('leaves.reject_hint')) ?></p>
      <div class="field"><label for="r-note"><?= e(t('leaves.decision')) ?> *</label><input class="input" id="r-note" name="note" required maxlength="255"></div>
    </div>
    <div class="dlg-foot"><button type="button" class="btn" data-close><?= e(t('common.cancel')) ?></button><button class="btn danger" type="submit"><?= icon('x') ?> <?= e(t('leaves.reject')) ?></button></div>
  </form>
</dialog>
