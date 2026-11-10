<?php /** @var array $v @var string $error @var string $detail @var array $missing @var bool $writable */
use App\Core\I18n;

$val = static fn (string $k, string $d = ''): string => e($v[$k] ?? $d);
?>
<div class="plain-box wide">
  <div class="plain-top">
    <span class="brand"><span class="brand-mark"><?= icon('clock') ?></span><span><?= e(t('app.name')) ?></span></span>
    <?php require ROOT . '/views/partials/lang_switch.php'; ?>
  </div>
  <div class="card">
    <h1 style="margin-bottom:4px"><?= e(t('install.title')) ?></h1>
    <p class="muted"><?= e(t('install.intro')) ?></p>
    <?php if ($missing) : ?><div class="flash err"><?= icon('alert') ?><span><?= e(t('install.missing_ext', ['list' => implode(', ', $missing)])) ?></span></div><?php endif; ?>
    <?php if (!$writable) : ?><div class="flash err"><?= icon('alert') ?><span><?= e(t('install.not_writable')) ?></span></div><?php endif; ?>
    <?php if ($error !== '') : ?><div class="flash err" role="alert"><?= icon('alert') ?><span><?= e($error) ?><?php if ($detail !== '') : ?><br><small dir="ltr"><?= e($detail) ?></small><?php endif; ?></span></div><?php endif; ?>
    <form method="post" action="<?= e(url('install')) ?>" class="stack" autocomplete="off">
      <?= csrf_field() ?>
      <h2><?= e(t('install.s_company')) ?></h2>
      <div class="form-grid">
        <div class="field wide"><label for="company"><?= e(t('install.company')) ?></label><input class="input" id="company" name="company" value="<?= $val('company') ?>" required maxlength="120"></div>
        <div class="field"><label for="lang"><?= e(t('install.lang')) ?></label>
          <select class="input" id="lang" name="lang"><?php foreach (I18n::LANGS as $c => $n) : ?><option value="<?= e($c) ?>"<?= sel($v['lang'] ?? I18n::lang(), $c) ?>><?= e($n) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="tz"><?= e(t('install.timezone')) ?></label><input class="input" id="tz" name="timezone" value="<?= $val('timezone', 'Africa/Algiers') ?>" list="zones" dir="ltr"><datalist id="zones"><?php foreach (\DateTimeZone::listIdentifiers() as $z) : ?><option value="<?= e($z) ?>"><?php endforeach; ?></datalist></div>
      </div>
      <h2><?= e(t('install.s_admin')) ?></h2>
      <div class="form-grid">
        <div class="field"><label for="au"><?= e(t('auth.username')) ?></label><input class="input" id="au" name="admin_user" value="<?= $val('admin_user', 'admin') ?>" required dir="ltr"></div>
        <div class="field"><label for="an"><?= e(t('install.admin_name')) ?></label><input class="input" id="an" name="admin_name" value="<?= $val('admin_name') ?>"></div>
        <div class="field"><label for="ap"><?= e(t('auth.password')) ?></label><input class="input" id="ap" name="admin_pass" type="password" required minlength="8" autocomplete="new-password"><span class="hint"><?= e(t('install.password_hint')) ?></span></div>
        <div class="field"><label for="ap2"><?= e(t('install.password2')) ?></label><input class="input" id="ap2" name="admin_pass2" type="password" required minlength="8" autocomplete="new-password"></div>
      </div>
      <h2><?= e(t('install.s_db')) ?></h2>
      <p class="muted" style="margin:0"><?= e(t('install.db_hint')) ?></p>
      <div class="form-grid">
        <div class="field"><label for="dh"><?= e(t('install.db_host')) ?></label><input class="input" id="dh" name="db_host" value="<?= $val('db_host', '127.0.0.1') ?>" dir="ltr"></div>
        <div class="field"><label for="dp"><?= e(t('install.db_port')) ?></label><input class="input" id="dp" name="db_port" value="<?= $val('db_port', '3306') ?>" dir="ltr"></div>
        <div class="field"><label for="du"><?= e(t('install.db_user')) ?></label><input class="input" id="du" name="db_user" value="<?= $val('db_user', 'root') ?>" dir="ltr"></div>
        <div class="field"><label for="dw"><?= e(t('install.db_pass')) ?></label><input class="input" id="dw" name="db_pass" type="password" dir="ltr" autocomplete="off"></div>
        <div class="field wide"><label for="dn"><?= e(t('install.db_name')) ?></label><input class="input" id="dn" name="db_name" value="<?= $val('db_name', 'attendance') ?>" dir="ltr"><span class="hint"><?= e(t('install.db_name_hint')) ?></span></div>
      </div>
      <label class="check"><input type="checkbox" name="demo" value="1"<?= chk(($v['demo'] ?? false) === true) ?>> <?= e(t('install.demo')) ?></label>
      <div class="row end"><button class="btn primary" type="submit"<?= ($missing || !$writable) ? ' disabled' : '' ?>><?= icon('check') ?> <?= e(t('install.go')) ?></button></div>
    </form>
  </div>
</div>
