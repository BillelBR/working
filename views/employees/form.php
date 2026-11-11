<?php /** @var array $e @var array $departments @var array $shifts @var array $errors @var ?array $old */
$g = static fn (string $k) => $old[$k] ?? ($e[$k] ?? '');
$inv = static fn (string $k): string => isset($errors[$k]) ? ' invalid' : '';
?>
<div class="page-head">
  <div class="grow"><h1><?= e($e['id'] ? t('employees.edit') : t('employees.new')) ?></h1></div>
  <a class="btn" href="<?= e(url($e['id'] ? 'employees/view?id=' . (int) $e['id'] : 'employees')) ?>"><?= e(t('common.cancel')) ?></a>
</div>
<form method="post" action="<?= e(url('employees/save')) ?>" class="stack">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $e['id'] ?>">
  <section class="card card-pad stack">
    <h2><?= e(t('employees.s_identity')) ?></h2>
    <div class="form-grid">
      <div class="field"><label for="code"><?= e(t('employees.code')) ?> *</label><input class="input num<?= $inv('code') ?>" id="code" name="code" value="<?= e($g('code')) ?>" required maxlength="30" dir="ltr"><span class="hint"><?= e(t('employees.code_hint')) ?></span><?= field_error($errors, 'code') ?></div>
      <div class="field"><label for="fn"><?= e(t('employees.first_name')) ?> *</label><input class="input<?= $inv('first_name') ?>" id="fn" name="first_name" value="<?= e($g('first_name')) ?>" required maxlength="80"><?= field_error($errors, 'first_name') ?></div>
      <div class="field"><label for="ln"><?= e(t('employees.last_name')) ?> *</label><input class="input<?= $inv('last_name') ?>" id="ln" name="last_name" value="<?= e($g('last_name')) ?>" required maxlength="80"><?= field_error($errors, 'last_name') ?></div>
      <div class="field"><label for="ph"><?= e(t('employees.phone')) ?></label><input class="input" id="ph" name="phone" value="<?= e($g('phone')) ?>" maxlength="30" dir="ltr"></div>
      <div class="field"><label for="em"><?= e(t('employees.email')) ?></label><input class="input<?= $inv('email') ?>" id="em" name="email" type="email" value="<?= e($g('email')) ?>" maxlength="120" dir="ltr"><?= field_error($errors, 'email') ?></div>
      <div class="field"><label for="nid"><?= e(t('employees.national_id')) ?></label><input class="input" id="nid" name="national_id" value="<?= e($g('national_id')) ?>" maxlength="40" dir="ltr"></div>
    </div>
  </section>
  <section class="card card-pad stack">
    <h2><?= e(t('employees.s_job')) ?></h2>
    <div class="form-grid">
      <div class="field"><label for="dep"><?= e(t('employees.department')) ?></label>
        <select class="input" id="dep" name="department_id"><option value=""><?= e(t('common.none')) ?></option><?php foreach ($departments as $d) : ?><option value="<?= (int) $d['id'] ?>"<?= sel($g('department_id'), $d['id']) ?>><?= e($d['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="nd"><?= e(t('employees.new_department')) ?></label><input class="input" id="nd" name="new_department" maxlength="100"></div>
      <div class="field"><label for="pos"><?= e(t('employees.position')) ?></label><input class="input" id="pos" name="position" value="<?= e($g('position')) ?>" maxlength="100"></div>
      <div class="field"><label for="shift"><?= e(t('employees.shift')) ?></label>
        <select class="input" id="shift" name="shift_id"><option value=""><?= e(t('employees.no_shift')) ?></option><?php foreach ($shifts as $s) : ?><option value="<?= (int) $s['id'] ?>"<?= sel($g('shift_id'), $s['id']) ?>><?= e($s['name']) ?> (<?= e(substr($s['start_time'], 0, 5)) ?>-<?= e(substr($s['end_time'], 0, 5)) ?>)</option><?php endforeach; ?></select>
        <span class="hint"><?= e(t('employees.shift_hint')) ?></span></div>
      <div class="field"><label for="hd"><?= e(t('employees.hire_date')) ?></label><input class="input<?= $inv('hire_date') ?>" id="hd" name="hire_date" type="date" value="<?= e($g('hire_date')) ?>"><?= field_error($errors, 'hire_date') ?></div>
      <div class="field"><label for="ed"><?= e(t('employees.end_date')) ?></label><input class="input<?= $inv('end_date') ?>" id="ed" name="end_date" type="date" value="<?= e($g('end_date')) ?>"><?= field_error($errors, 'end_date') ?></div>
      <div class="field"><label for="sal"><?= e(t('employees.salary')) ?></label><input class="input num<?= $inv('base_salary') ?>" id="sal" name="base_salary" inputmode="decimal" value="<?= e($g('base_salary')) ?>" dir="ltr"><span class="hint"><?= e(t('employees.salary_hint')) ?></span><?= field_error($errors, 'base_salary') ?></div>
      <div class="field"><label for="st"><?= e(t('employees.status')) ?></label>
        <select class="input" id="st" name="status"><option value="active"<?= sel($g('status'), 'active') ?>><?= e(t('employees.active')) ?></option><option value="suspended"<?= sel($g('status'), 'suspended') ?>><?= e(t('employees.suspended')) ?></option><option value="inactive"<?= sel($g('status'), 'inactive') ?>><?= e(t('employees.inactive')) ?></option></select></div>
    </div>
  </section>
  <section class="card card-pad stack">
    <h2><?= e(t('employees.s_clock')) ?></h2>
    <div class="form-grid">
      <div class="field"><label for="pin"><?= e(t('employees.pin')) ?></label><input class="input num<?= $inv('pin') ?>" id="pin" name="pin" inputmode="numeric" pattern="\d{6,8}" maxlength="8" autocomplete="new-password" dir="ltr" placeholder="<?= $e['pin_hash'] ? '••••' : '' ?>">
        <span class="hint"><?= e($e['pin_hash'] ? t('employees.pin_keep') : t('employees.pin_hint')) ?></span><?= field_error($errors, 'pin') ?></div>
      <div class="field wide"><label for="notes"><?= e(t('employees.notes')) ?></label><textarea class="input" id="notes" name="notes" maxlength="2000"><?= e($g('notes')) ?></textarea></div>
    </div>
  </section>
  <div class="row end"><a class="btn" href="<?= e(url('employees')) ?>"><?= e(t('common.cancel')) ?></a><button class="btn primary" type="submit"><?= icon('check') ?> <?= e(t('common.save')) ?></button></div>
</form>
