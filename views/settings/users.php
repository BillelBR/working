<?php /** @var array $users */ ?>
<div class="page-head">
  <div class="grow"><h1><?= e(t('nav.users')) ?></h1><p><?= e(t('users.intro')) ?></p></div>
  <button type="button" class="btn primary" data-dialog="dlg-user" data-title="<?= e(t('users.add')) ?>" data-fill='<?= e(json_encode(['id' => 0, 'username' => '', 'full_name' => '', 'role' => 'hr', 'active' => '1'])) ?>'><?= icon('plus') ?> <?= e(t('users.add')) ?></button>
</div>
<div class="card"><div class="table-wrap">
<table class="table">
  <thead><tr><th><?= e(t('auth.username')) ?></th><th><?= e(t('employees.name')) ?></th><th><?= e(t('users.role')) ?></th><th><?= e(t('users.last_login')) ?></th><th><?= e(t('employees.status')) ?></th><th></th></tr></thead>
  <tbody>
  <?php foreach ($users as $u) : ?>
    <tr>
      <td class="num"><b><?= e($u['username']) ?></b></td><td><?= e($u['full_name']) ?></td>
      <td><?= badge($u['role'] === 'admin' ? 'primary' : '', t('role.' . $u['role'])) ?></td>
      <td class="num"><small><?= e($u['last_login'] ? fmt_dt($u['last_login']) : '-') ?></small></td>
      <td><?= $u['active'] ? badge('ok', t('employees.active')) : badge('', t('employees.inactive')) ?></td>
      <td class="actions"><button type="button" class="btn sm" data-dialog="dlg-user" data-title="<?= e(t('users.edit')) ?>" data-fill='<?= e(json_encode(['id' => (int) $u['id'], 'username' => $u['username'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'active' => (string) $u['active']])) ?>'><?= icon('edit') ?> <?= e(t('common.edit')) ?></button></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div></div>
<p class="muted" style="margin-top:12px"><?= icon('info') ?> <?= e(t('users.roles_hint')) ?> <?= e(t('users.guard_hint')) ?></p>

<dialog id="dlg-user">
  <form method="post" action="<?= e(url('users/save')) ?>" autocomplete="off">
    <?= csrf_field() ?><input type="hidden" name="id" value="0">
    <div class="dlg-head"><h2 data-dlg-title><?= e(t('users.add')) ?></h2><button type="button" class="btn icon-only ghost" data-close aria-label="<?= e(t('common.close')) ?>"><?= icon('x') ?></button></div>
    <div class="dlg-body stack">
      <div class="form-grid">
        <div class="field"><label for="u-name"><?= e(t('auth.username')) ?></label><input class="input" id="u-name" name="username" required maxlength="60" dir="ltr"></div>
        <div class="field"><label for="u-full"><?= e(t('install.admin_name')) ?></label><input class="input" id="u-full" name="full_name" required maxlength="120"></div>
        <div class="field"><label for="u-role"><?= e(t('users.role')) ?></label><select class="input" id="u-role" name="role"><option value="hr"><?= e(t('role.hr')) ?></option><option value="admin"><?= e(t('role.admin')) ?></option><option value="guard"><?= e(t('role.guard')) ?></option></select></div>
        <div class="field"><label for="u-act"><?= e(t('employees.status')) ?></label><select class="input" id="u-act" name="active"><option value="1"><?= e(t('employees.active')) ?></option><option value="0"><?= e(t('employees.inactive')) ?></option></select></div>
        <div class="field wide"><label for="u-pass"><?= e(t('auth.password')) ?></label><input class="input" id="u-pass" name="password" type="password" minlength="8" autocomplete="new-password"><span class="hint"><?= e(t('users.password_hint')) ?></span></div>
      </div>
    </div>
    <div class="dlg-foot"><button type="button" class="btn" data-close><?= e(t('common.cancel')) ?></button><button class="btn primary" type="submit"><?= icon('check') ?> <?= e(t('common.save')) ?></button></div>
  </form>
</dialog>
