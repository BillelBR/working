<?php /** @var string $company @var string $base @var bool $local @var bool $qrRequired */ ?>
<div class="page-head">
  <div class="grow"><h1><?= e(t('nav.kiosk')) ?></h1><p><?= e(t('kiosk.intro')) ?></p></div>
  <a class="btn" href="<?= e(url('settings')) ?>"><?= icon('settings') ?> <?= e(t('nav.settings')) ?></a>
</div>
<?php if ($local) : ?><div class="flash err"><?= icon('alert') ?><span><?= e(t('kiosk.local_warning')) ?></span></div><?php endif; ?>
<?php if (!$qrRequired) : ?><div class="flash err" style="background:var(--warn-soft);color:var(--warn);border-color:transparent"><?= icon('info') ?><span><?= e(t('kiosk.qr_off')) ?></span></div><?php endif; ?>
<div class="card kiosk" id="kiosk" data-token="<?= e(url('kiosk/token')) ?>" data-vendor="<?= e(asset('vendor/qrcode.js')) ?>">
  <h2 style="margin-bottom:6px"><?= e($company) ?></h2>
  <div class="clock-time" id="kiosk-time" data-now="<?= time() * 1000 ?>" data-tz="<?= (int) date('Z') ?>"><?= e(date('H:i:s')) ?></div>
  <p class="muted"><?= e(t('kiosk.scan')) ?></p>
  <div class="qr" id="kiosk-qr" aria-label="QR"></div>
  <p class="muted" style="margin-top:14px"><small id="kiosk-url" class="num" dir="ltr"></small></p>
  <p class="muted"><small><?= e(t('kiosk.rotates')) ?></small></p>
</div>
<script src="<?= e(asset('vendor/qrcode.js')) ?>"></script>
<script src="<?= e(asset('js/kiosk.js')) ?>" defer></script>
