<?php /** @var string $error @var string $company @var string $prefill */ ?>
<div class="plain-box">
  <div class="plain-top">
    <span class="brand"><span class="brand-mark"><?= icon('clock') ?></span><span><?= e($company) ?><small class="muted"><?= e(t('portal.title')) ?></small></span></span>
    <?php require ROOT . '/views/partials/lang_switch.php'; ?>
  </div>
  <div class="card">
    <h1 style="margin-bottom:4px"><?= e(t('portal.login_title')) ?></h1>
    <p class="muted"><?= e(t('portal.login_intro')) ?></p>
    <?php foreach (flashes() as [$type, $msg]) : ?><div class="flash <?= $type === 'ok' ? 'ok' : 'err' ?>"><?= e($msg) ?></div><?php endforeach; ?>
    <?php if ($error !== '') : ?><div class="flash err" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
    <form method="post" action="<?= e(url('me/login')) ?>" class="stack" autocomplete="off">
      <?= csrf_field() ?>
      <div class="field"><label for="code"><?= e(t('clock.code')) ?></label><input class="input num" id="code" name="code" required maxlength="30" dir="ltr" value="<?= e($prefill ?? '') ?>"<?= ($prefill ?? '') === '' ? ' autofocus' : '' ?> autocomplete="username"></div>
      <div class="field"><label for="pin"><?= e(t('clock.pin')) ?></label><input class="input pin-input" id="pin" name="pin"<?= ($prefill ?? '') !== '' ? ' autofocus' : '' ?> type="password" inputmode="numeric" pattern="\d{4,8}" maxlength="8" required dir="ltr" autocomplete="current-password"><span class="hint"><?= e(t('portal.pin_hint')) ?></span></div>
      <button class="btn primary" type="submit" style="min-height:48px"><?= e(t('auth.signin')) ?></button>
    </form>
    <p class="muted" style="margin:16px 0 0;text-align:center"><small><a href="<?= e(url('clock')) ?>"><?= icon('clock') ?> <?= e(t('auth.clock_link')) ?></a> · <a href="<?= e(url('login')) ?>"><?= e(t('clock.admin_link')) ?></a></small></p>
  </div>
</div>
