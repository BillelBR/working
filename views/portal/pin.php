<div class="page-head"><div class="grow"><h1><?= e(t('portal.pin')) ?></h1><p><?= e(t('portal.pin_intro')) ?></p></div></div>
<form method="post" action="<?= e(url('me/pin')) ?>" class="card card-pad stack" style="max-width:520px" autocomplete="off">
  <?= csrf_field() ?>
  <div class="field"><label for="cur"><?= e(t('portal.current_pin')) ?></label><input class="input pin-input" id="cur" name="current_pin" type="password" inputmode="numeric" pattern="\d{4,8}" maxlength="8" required dir="ltr" autocomplete="current-password"></div>
  <div class="field"><label for="n1"><?= e(t('portal.new_pin')) ?></label><input class="input pin-input" id="n1" name="new_pin" type="password" inputmode="numeric" pattern="\d{4,8}" maxlength="8" required dir="ltr" autocomplete="new-password"><span class="hint"><?= e(t('employees.pin_hint')) ?></span></div>
  <div class="field"><label for="n2"><?= e(t('portal.new_pin2')) ?></label><input class="input pin-input" id="n2" name="new_pin2" type="password" inputmode="numeric" pattern="\d{4,8}" maxlength="8" required dir="ltr" autocomplete="new-password"></div>
  <div><button class="btn primary" type="submit"><?= icon('key') ?> <?= e(t('portal.change_pin')) ?></button></div>
</form>
