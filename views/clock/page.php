<?php /** @var array $rules @var string $q @var ?array $result @var string $company */
use App\Core\Settings;
?>
<div class="plain-box">
  <div class="plain-top">
    <span class="brand"><span class="brand-mark"><?= icon('clock') ?></span><span><?= e($company) ?><small class="muted"><?= e(t('clock.title')) ?></small></span></span>
    <?php require ROOT . '/views/partials/lang_switch.php'; ?>
  </div>
  <div class="card" id="clock-app"
       data-url="<?= e(url('clock')) ?>" data-csrf="<?= e(\App\Core\Csrf::token()) ?>"
       data-geo="<?= $rules['geo'] ? '1' : '0' ?>" data-selfie="<?= $rules['selfie'] ? '1' : '0' ?>" data-qr="<?= $rules['qr'] ? '1' : '0' ?>"
       data-msg-geo="<?= e(t('clock.err_geo_denied')) ?>" data-msg-cam="<?= e(t('clock.err_cam_denied')) ?>" data-msg-wait="<?= e(t('clock.wait')) ?>" data-msg-net="<?= e(t('clock.err_net')) ?>">
    <div class="clock-time" id="clock-time" data-now="<?= time() * 1000 ?>" data-tz="<?= (int) date('Z') ?>"><?= e(date('H:i:s')) ?></div>
    <div class="clock-date"><?= e(weekday_name((int) date('w'))) ?> <span class="num"><?= e(fmt_date(date('Y-m-d'))) ?></span></div>

    <div id="clock-result" class="clock-result<?= $result ? ($result['ok'] ? ' ok' : ' err') : '' ?>" role="status" aria-live="polite"<?= $result ? '' : ' hidden' ?>>
      <?php if ($result) : ?><div class="big"><?= e($result['message']) ?></div><?php endif; ?>
    </div>

    <?php if (!$rules['enabled']) : ?>
      <div class="flash err"><?= icon('alert') ?><span><?= e(t('clock.err_disabled')) ?></span></div>
    <?php elseif ($rules['qr'] && $q === '') : ?>
      <div class="flash err"><?= icon('qr') ?><span><?= e(t('clock.need_qr')) ?></span></div>
    <?php else : ?>
    <form method="post" action="<?= e(url('clock')) ?>" id="clock-form" class="stack" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="q" value="<?= e($q) ?>"><input type="hidden" name="lat" value=""><input type="hidden" name="lng" value=""><input type="hidden" name="selfie" value="">
      <div class="field"><label for="code"><?= e(t('clock.code')) ?></label><input class="input num" id="code" name="code" inputmode="text" autocomplete="off" required maxlength="30" dir="ltr" autofocus></div>
      <div class="field"><label for="pin"><?= e(t('clock.pin')) ?></label><input class="input pin-input" id="pin" name="pin" type="password" inputmode="numeric" pattern="\d{4,8}" maxlength="8" autocomplete="off" required dir="ltr"></div>
      <?php if ($rules['selfie']) : ?>
        <div class="selfie-box" id="selfie-box"><video id="selfie-video" playsinline muted></video></div>
        <p class="muted" style="margin:0"><small><?= icon('info') ?> <?= e(t('clock.selfie_note')) ?></small></p>
      <?php endif; ?>
      <?php if ($rules['geo']) : ?><p class="muted" style="margin:0"><small><?= icon('info') ?> <?= e(t('clock.geo_note')) ?></small></p><?php endif; ?>
      <button class="btn primary" type="submit" id="clock-btn" style="min-height:52px;font-size:1.1rem"><?= icon('check') ?> <?= e(t('clock.punch')) ?></button>
    </form>
    <?php endif; ?>
  </div>
  <p class="muted" style="text-align:center;margin-top:14px"><small><a href="<?= e(url('me/login')) ?>"><?= e(t('auth.portal_link')) ?></a> · <a href="<?= e(url('login')) ?>"><?= e(t('clock.admin_link')) ?></a></small></p>
</div>
<script src="<?= e(asset('js/clock.js')) ?>" defer></script>
