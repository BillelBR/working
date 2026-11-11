<?php /** @var array $e @var array $sum @var array $days @var array $payments @var array $leaves */ ?>
<div class="page-head">
  <div class="person grow"><?= avatar($e) ?><div><h1><?= e(person_name($e)) ?></h1><p><?= e(trim(($e['position'] ?? '') . ' · ' . ($e['dept'] ?? ''), ' ·')) ?> <?= $e['status'] === 'inactive' ? badge('', t('employees.inactive')) : ($e['status'] === 'suspended' ? badge('warn', t('employees.suspended')) : '') ?></p></div></div>
  <a class="btn" href="<?= e(url('employees')) ?>"><?= icon('chev-left', 'flip') ?> <?= e(t('common.back')) ?></a>
  <a class="btn primary" href="<?= e(url('employees/edit?id=' . (int) $e['id'])) ?>"><?= icon('edit') ?> <?= e(t('common.edit')) ?></a>
</div>

<div class="grid stats" style="margin-bottom:16px">
  <div class="card stat ok"><span class="label"><?= e(t('reports.present')) ?> · <?= e(t('employees.this_month')) ?></span><span class="value"><?= (int) $sum['present'] ?></span></div>
  <div class="card stat bad"><span class="label"><?= e(t('reports.absent')) ?></span><span class="value"><?= (int) $sum['absent'] ?></span></div>
  <div class="card stat warn"><span class="label"><?= e(t('reports.late_days')) ?></span><span class="value"><?= (int) $sum['late_days'] ?></span><span class="sub"><?= e(fmt_min((int) $sum['late_min'])) ?></span></div>
  <div class="card stat info"><span class="label"><?= e(t('reports.overtime_min')) ?></span><span class="value num"><?= e(hours((int) $sum['overtime'])) ?>h</span></div>
  <div class="card stat"><span class="label"><?= e(t('reports.worked_min')) ?></span><span class="value num"><?= e(hours((int) $sum['worked'])) ?>h</span></div>
</div>

<div class="grid cols-2" style="margin-bottom:16px">
  <section class="card card-pad">
    <h2 style="margin-bottom:12px"><?= e(t('employees.s_identity')) ?></h2>
    <dl class="kv">
      <dt><?= e(t('employees.code')) ?></dt><dd class="num"><?= e($e['code']) ?></dd>
      <dt><?= e(t('employees.phone')) ?></dt><dd dir="ltr" style="text-align:start"><?= e($e['phone'] ?? '') ?: '-' ?></dd>
      <dt><?= e(t('employees.email')) ?></dt><dd dir="ltr" style="text-align:start"><?= e($e['email'] ?? '') ?: '-' ?></dd>
      <dt><?= e(t('employees.national_id')) ?></dt><dd dir="ltr" style="text-align:start"><?= e($e['national_id'] ?? '') ?: '-' ?></dd>
      <dt><?= e(t('employees.shift')) ?></dt><dd><?= $e['shift_name'] ? e($e['shift_name']) : badge('warn', t('employees.no_shift')) ?></dd>
      <dt><?= e(t('employees.hire_date')) ?></dt><dd><?= e(fmt_date($e['hire_date'])) ?: '-' ?></dd>
      <dt><?= e(t('employees.salary')) ?></dt><dd><?= e(money($e['base_salary'])) ?></dd>
    </dl>
  </section>
  <section class="card card-pad stack">
    <h2><?= e(t('employees.s_clock')) ?></h2>
    <p class="muted" style="margin:0"><?= e($e['pin_hash'] ? t('employees.pin_is_set') : t('employees.pin_not_set')) ?></p>
    <p class="muted" style="margin:0"><small><?= icon('info') ?> <?= e(t('employees.portal_hint')) ?></small></p>
    <form method="post" action="<?= e(url('employees/pin')) ?>" class="row">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $e['id'] ?>">
      <input class="input num" name="pin" inputmode="numeric" pattern="\d{6,8}" maxlength="8" placeholder="<?= e(t('employees.pin_new')) ?>" autocomplete="new-password" style="flex:1;min-width:140px" required dir="ltr">
      <button class="btn" type="submit"><?= icon('key') ?> <?= e(t('employees.pin_set_btn')) ?></button>
    </form>
    <a class="btn" href="<?= e(url('employees/welcome?id=' . (int) $e['id'])) ?>"><?= icon('check') ?> <?= e(t('welcome.open_checklist')) ?></a>
    <?php if ($e['status'] === 'active') : ?>
    <form method="post" action="<?= e(url('employees/access/send')) ?>"<?= $e['pin_hash'] ? ' data-confirm="' . e(t('access.confirm_new')) . '"' : '' ?>>
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $e['id'] ?>">
      <button class="btn primary" type="submit"><?= icon('send') ?> <?= e(t('access.send_btn')) ?></button>
    </form>
    <?php endif; ?>
    <a class="btn" href="<?= e(url('employees/biometrics?id=' . (int) $e['id'])) ?>"><?= icon('face') ?> <?= e(t('gate.emp_manage')) ?></a>
    <p class="muted" style="margin:0"><small><?= icon('info') ?> <?= e(t('gate.emp_hint')) ?></small></p>
    <hr style="border:0;border-top:1px solid var(--border);width:100%">
    <h2><?= icon('shield') ?> <?= e(t('employees.state_title')) ?></h2>
    <div class="row">
      <?php if ($e['status'] === 'active') : ?><?= badge('ok', t('employees.active')) ?>
      <?php elseif ($e['status'] === 'suspended') : ?><?= badge('warn', t('employees.suspended')) ?>
      <?php else : ?><?= badge('bad', t('employees.inactive')) ?><?php endif; ?>
      <?php if ($e['status'] === 'suspended' && $e['status_until']) : ?><small class="muted"><?= e(t('employees.until', ['date' => fmt_date($e['status_until'])])) ?></small><?php endif; ?>
      <?php if ($e['status'] === 'inactive' && $e['end_date']) : ?><small class="muted"><?= e(t('employees.left_on', ['date' => fmt_date($e['end_date'])])) ?></small><?php endif; ?>
    </div>
    <?php if ($e['status'] !== 'active' && $e['status_note']) : ?><p class="muted" style="margin:0"><?= e($e['status_note']) ?></p><?php endif; ?>
    <?php if ($e['status'] !== 'active') : ?><p class="muted" style="margin:0"><small><?= icon('info') ?> <?= e(t('employees.blocked_hint')) ?></small></p><?php endif; ?>
    <div class="row">
      <?php if ($e['status'] !== 'active') : ?>
      <form method="post" action="<?= e(url('employees/status')) ?>" data-confirm="<?= e(t('employees.confirm_activate')) ?>">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $e['id'] ?>"><input type="hidden" name="to" value="active">
        <button class="btn primary" type="submit"><?= icon('check') ?> <?= e(t('employees.activate')) ?></button>
      </form>
      <?php endif; ?>
      <?php if ($e['status'] === 'active') : ?><button type="button" class="btn" data-dialog="dlg-suspend"><?= icon('alert') ?> <?= e(t('employees.suspend')) ?></button><?php endif; ?>
      <?php if ($e['status'] !== 'inactive') : ?><button type="button" class="btn danger" data-dialog="dlg-leave"><?= icon('logout') ?> <?= e(t('employees.end_employment')) ?></button><?php endif; ?>
    </div>
  </section>
</div>

<section class="card" style="margin-bottom:16px">
  <div class="card-head"><h2><?= e(t('employees.last_days')) ?></h2></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th><?= e(t('common.date')) ?></th><th><?= e(t('attendance.status')) ?></th><th><?= e(t('attendance.in')) ?></th><th><?= e(t('attendance.out')) ?></th><th><?= e(t('attendance.worked')) ?></th><th><?= e(t('attendance.late')) ?></th><th><?= e(t('attendance.overtime')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($days as $d) : ?>
      <tr>
        <td class="nowrap"><span class="num"><?= e(fmt_date($d['work_date'])) ?></span> <small class="muted"><?= e(weekday_name((int) date('w', strtotime($d['work_date'])))) ?></small></td>
        <td><?= status_badge($d['status']) ?> <?= anomaly_badges($d['anomalies']) ?></td>
        <td class="num"><?= e(fmt_time($d['first_in'])) ?></td><td class="num"><?= e(fmt_time($d['last_out'])) ?></td>
        <td class="num"><?= $d['worked_minutes'] > 0 ? e(fmt_min((int) $d['worked_minutes'])) : '' ?></td>
        <td class="num"><?= $d['late_minutes'] > 0 ? '<span class="badge warn">' . e(fmt_min((int) $d['late_minutes'])) . '</span>' : '' ?></td>
        <td class="num"><?= $d['overtime_minutes'] > 0 ? e(fmt_min((int) $d['overtime_minutes'])) : '' ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$days) : ?><tr><td colspan="7" class="empty"><?= e(t('common.nothing')) ?></td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>

<div class="grid cols-2">
  <section class="card">
    <div class="card-head"><h2><?= e(t('nav.payroll')) ?></h2></div>
    <div class="table-wrap"><table class="table">
      <thead><tr><th><?= e(t('payroll.period')) ?></th><th><?= e(t('payroll.net')) ?></th><th><?= e(t('payroll.status')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($payments as $p) : ?>
        <tr><td class="num"><?= e($p['period']) ?></td><td class="num"><?= e(money($p['net_amount'])) ?></td><td><?= $p['status'] === 'paid' ? badge('ok', t('payroll.paid')) : badge($p['due_date'] < date('Y-m-d') ? 'bad' : 'warn', t($p['due_date'] < date('Y-m-d') ? 'payroll.overdue' : 'payroll.due')) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$payments) : ?><tr><td colspan="3" class="empty"><?= e(t('common.nothing')) ?></td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </section>
  <section class="card">
    <div class="card-head"><h2><?= e(t('nav.leaves')) ?></h2></div>
    <div class="table-wrap"><table class="table">
      <thead><tr><th><?= e(t('leaves.type')) ?></th><th><?= e(t('leaves.from')) ?></th><th><?= e(t('leaves.to')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($leaves as $l) : ?>
        <tr><td><?= e(t('leave.type.' . $l['type'])) ?></td><td class="num"><?= e(fmt_date($l['start_date'])) ?></td><td class="num"><?= e(fmt_date($l['end_date'])) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$leaves) : ?><tr><td colspan="3" class="empty"><?= e(t('common.nothing')) ?></td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </section>
</div>

<dialog id="dlg-suspend">
  <form method="post" action="<?= e(url('employees/status')) ?>">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $e['id'] ?>"><input type="hidden" name="to" value="suspended">
    <div class="dlg-head"><h2><?= e(t('employees.suspend')) ?></h2><button type="button" class="btn icon-only ghost" data-close aria-label="<?= e(t('common.close')) ?>"><?= icon('x') ?></button></div>
    <div class="dlg-body stack">
      <p class="muted" style="margin:0"><?= e(t('employees.suspend_hint')) ?></p>
      <div class="field"><label for="s-note"><?= e(t('employees.reason')) ?></label><input class="input" id="s-note" name="note" maxlength="255"></div>
      <div class="field"><label for="s-date"><?= e(t('employees.suspend_until')) ?></label><input class="input" id="s-date" name="date" type="date" min="<?= e(date('Y-m-d')) ?>"><span class="hint"><?= e(t('employees.suspend_until_hint')) ?></span></div>
    </div>
    <div class="dlg-foot"><button type="button" class="btn" data-close><?= e(t('common.cancel')) ?></button><button class="btn danger" type="submit"><?= e(t('employees.suspend')) ?></button></div>
  </form>
</dialog>
<dialog id="dlg-leave">
  <form method="post" action="<?= e(url('employees/status')) ?>">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $e['id'] ?>"><input type="hidden" name="to" value="inactive">
    <div class="dlg-head"><h2><?= e(t('employees.end_employment')) ?></h2><button type="button" class="btn icon-only ghost" data-close aria-label="<?= e(t('common.close')) ?>"><?= icon('x') ?></button></div>
    <div class="dlg-body stack">
      <p class="muted" style="margin:0"><?= e(t('employees.confirm_deactivate')) ?></p>
      <div class="field"><label for="l-note"><?= e(t('employees.reason')) ?></label><input class="input" id="l-note" name="note" maxlength="255"></div>
      <div class="field"><label for="l-date"><?= e(t('employees.end_date')) ?></label><input class="input" id="l-date" name="date" type="date" value="<?= e(date('Y-m-d')) ?>"></div>
    </div>
    <div class="dlg-foot"><button type="button" class="btn" data-close><?= e(t('common.cancel')) ?></button><button class="btn danger" type="submit"><?= e(t('employees.end_employment')) ?></button></div>
  </form>
</dialog>
