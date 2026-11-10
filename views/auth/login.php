<?php /** @var string $next @var string $error */ use App\Core\Settings; ?>
<div class="plain-box">
  <div class="plain-top">
    <span class="brand"><span class="brand-mark"><?= icon('clock') ?></span><span><?= e(t('app.name')) ?><small class="muted"><?= e(Settings::get('company_name')) ?></small></span></span>
    <?php require ROOT . '/views/partials/lang_switch.php'; ?>
  </div>
  <div class="card">
    <h1 style="margin-bottom:4px"><?= e(t('auth.title')) ?></h1>
    <p class="muted"><?= e(t('auth.intro')) ?></p>
    <?php foreach (flashes() as [$type, $msg]) : ?>
      <div class="flash <?= $type === 'ok' ? 'ok' : 'err' ?>"><?= e($msg) ?></div>
    <?php endforeach; ?>
    <?php if ($error !== '') : ?><div class="flash err" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
    <form method="post" action="<?= e(url('login')) ?>" class="stack">
      <?= csrf_field() ?>
      <input type="hidden" name="next" value="<?= e($next) ?>">
      <div class="field"><label for="u"><?= e(t('auth.username')) ?></label><input class="input" id="u" name="username" autocomplete="username" required autofocus></div>
      <div class="field"><label for="p"><?= e(t('auth.password')) ?></label><input class="input" id="p" name="password" type="password" autocomplete="current-password" required></div>
      <button class="btn primary" type="submit"><?= e(t('auth.signin')) ?></button>
    </form>
    <p class="muted" style="margin:16px 0 0;text-align:center"><a href="<?= e(url('clock')) ?>"><?= icon('clock') ?> <?= e(t('auth.clock_link')) ?></a><br><a href="<?= e(url('me/login')) ?>"><?= icon('user') ?> <?= e(t('auth.portal_link')) ?></a></p>
  </div>
</div>
