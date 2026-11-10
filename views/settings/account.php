<?php /** @var array $me */ ?>
<div class="page-head"><div class="grow"><h1><?= e(t('nav.account')) ?></h1></div></div>
<form method="post" action="<?= e(url('account/save')) ?>" class="stack" style="max-width:640px" autocomplete="off">
  <?= csrf_field() ?>
  <section class="card card-pad stack">
    <div class="form-grid">
      <div class="field"><label><?= e(t('auth.username')) ?></label><div class="input num" style="display:flex;align-items:center"><?= e($me['username']) ?></div></div>
      <div class="field"><label><?= e(t('users.role')) ?></label><div class="input" style="display:flex;align-items:center"><?= e(t('role.' . $me['role'])) ?></div></div>
      <div class="field wide"><label for="fn"><?= e(t('install.admin_name')) ?></label><input class="input" id="fn" name="full_name" value="<?= e($me['full_name']) ?>" required maxlength="120"></div>
    </div>
  </section>
  <section class="card card-pad stack">
    <h2><?= icon('key') ?> <?= e(t('account.change_password')) ?></h2>
    <div class="form-grid">
      <div class="field"><label for="cp"><?= e(t('account.current')) ?></label><input class="input" id="cp" name="current_password" type="password" autocomplete="current-password"></div>
      <div class="field"><label for="np"><?= e(t('account.new')) ?></label><input class="input" id="np" name="new_password" type="password" minlength="8" autocomplete="new-password"><span class="hint"><?= e(t('account.hint')) ?></span></div>
    </div>
  </section>
  <div class="row end"><button class="btn primary" type="submit"><?= icon('check') ?> <?= e(t('common.save')) ?></button></div>
</form>
