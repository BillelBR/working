<?php /** @var array $s @var array $zones */
use App\Core\I18n;

$b = static fn (string $k): string => chk(($s[$k] ?? '0') === '1');
?>
<div class="page-head"><div class="grow"><h1><?= e(t('nav.settings')) ?></h1><p><?= e(t('settings.intro')) ?></p></div></div>
<form method="post" action="<?= e(url('settings/save')) ?>" class="stack" enctype="multipart/form-data">
  <?= csrf_field() ?>

  <section class="card card-pad stack">
    <h2><?= icon('settings') ?> <?= e(t('settings.s_general')) ?></h2>
    <div class="form-grid">
      <div class="field wide"><label for="company"><?= e(t('install.company')) ?></label><input class="input" id="company" name="company_name" value="<?= e($s['company_name']) ?>" required maxlength="120"></div>
      <div class="field"><label for="dl"><?= e(t('install.lang')) ?></label><select class="input" id="dl" name="default_lang"><?php foreach (I18n::LANGS as $c => $n) : ?><option value="<?= e($c) ?>"<?= sel($s['default_lang'], $c) ?>><?= e($n) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="tz"><?= e(t('install.timezone')) ?></label><input class="input" id="tz" name="timezone" value="<?= e($s['timezone']) ?>" list="zones" dir="ltr"><datalist id="zones"><?php foreach ($zones as $z) : ?><option value="<?= e($z) ?>"><?php endforeach; ?></datalist></div>
      <div class="field"><label for="cur"><?= e(t('settings.currency')) ?></label><input class="input" id="cur" name="currency" value="<?= e($s['currency']) ?>" maxlength="8" dir="ltr"></div>
    </div>
  </section>

  <section class="card card-pad stack">
    <h2><?= icon('wallet') ?> <?= e(t('settings.s_payroll')) ?></h2>
    <div class="form-grid">
      <div class="field"><label for="pd"><?= e(t('settings.pay_day')) ?></label><input class="input num" id="pd" name="pay_day" type="number" min="0" max="31" value="<?= (int) $s['pay_day'] ?>"><span class="hint"><?= e(t('settings.pay_day_hint')) ?></span></div>
      <div class="field"><label for="ps"><?= e(t('settings.payroll_start')) ?></label><input class="input num" id="ps" name="payroll_start" type="month" value="<?= e($s['payroll_start']) ?>"><span class="hint"><?= e(t('settings.payroll_start_hint')) ?></span></div>
    </div>
  </section>

  <section class="card card-pad stack">
    <h2><?= icon('calendar-check') ?> <?= e(t('settings.s_attendance')) ?></h2>
    <div class="form-grid">
      <div class="field"><label for="dd"><?= e(t('settings.dedupe')) ?> (min)</label><input class="input num" id="dd" name="dedupe_minutes" type="number" min="0" max="60" value="<?= (int) $s['dedupe_minutes'] ?>"><span class="hint"><?= e(t('settings.dedupe_hint')) ?></span></div>
      <div class="field"><label for="wb"><?= e(t('settings.window_before')) ?> (min)</label><input class="input num" id="wb" name="window_before" type="number" min="0" max="720" value="<?= (int) $s['window_before'] ?>"><span class="hint"><?= e(t('settings.window_hint')) ?></span></div>
      <div class="field"><label for="wa"><?= e(t('settings.window_after')) ?> (min)</label><input class="input num" id="wa" name="window_after" type="number" min="0" max="1080" value="<?= (int) $s['window_after'] ?>"></div>
    </div>
  </section>

  <section class="card card-pad stack">
    <h2><?= icon('clock') ?> <?= e(t('settings.s_clock')) ?></h2>
    <p class="muted" style="margin:0"><?= e(t('settings.clock_intro')) ?></p>
    <div class="form-grid">
      <div class="field wide"><label class="check"><input type="checkbox" name="clock_enabled" value="1"<?= $b('clock_enabled') ?>> <?= e(t('settings.clock_enabled')) ?></label></div>
      <div class="field wide"><label class="check"><input type="checkbox" name="clock_require_qr" value="1"<?= $b('clock_require_qr') ?>> <?= e(t('settings.clock_qr')) ?></label><span class="hint"><?= e(t('settings.clock_qr_hint')) ?></span></div>
      <div class="field wide"><label for="nets"><?= e(t('settings.clock_nets')) ?></label><textarea class="input" id="nets" name="clock_allowed_nets" dir="ltr" placeholder="192.168.1.0/24"><?= e($s['clock_allowed_nets']) ?></textarea><span class="hint"><?= e(t('settings.clock_nets_hint')) ?></span></div>
      <div class="field"><label for="pcc"><?= e(t('settings.phone_country')) ?></label><input class="input num" id="pcc" name="phone_country" value="<?= e($s['phone_country']) ?>" inputmode="numeric" maxlength="4" dir="ltr" style="max-width:120px"><span class="hint"><?= e(t('settings.phone_country_hint')) ?></span></div>
      <div class="field wide"><label for="pu"><?= e(t('settings.public_url')) ?></label><input class="input" id="pu" name="public_url" value="<?= e($s['public_url']) ?>" dir="ltr" placeholder="http://192.168.1.10:8080"><span class="hint"><?= e(t('settings.public_url_hint')) ?></span></div>
      <div class="field wide"><label class="check"><input type="checkbox" name="clock_geo_enabled" value="1"<?= $b('clock_geo_enabled') ?>> <?= e(t('settings.clock_geo')) ?></label><span class="hint"><?= e(t('settings.https_hint')) ?></span></div>
      <div class="field"><label for="lat"><?= e(t('settings.lat')) ?></label><input class="input num" id="lat" name="clock_lat" value="<?= e($s['clock_lat']) ?>" dir="ltr" inputmode="decimal"></div>
      <div class="field"><label for="lng"><?= e(t('settings.lng')) ?></label><input class="input num" id="lng" name="clock_lng" value="<?= e($s['clock_lng']) ?>" dir="ltr" inputmode="decimal"></div>
      <div class="field"><label for="rad"><?= e(t('settings.radius')) ?> (m)</label><input class="input num" id="rad" name="clock_radius" type="number" min="20" max="5000" value="<?= (int) $s['clock_radius'] ?>"></div>
      <div class="field wide"><label class="check"><input type="checkbox" name="clock_require_selfie" value="1"<?= $b('clock_require_selfie') ?>> <?= e(t('settings.clock_selfie')) ?></label><span class="hint"><?= e(t('settings.https_hint')) ?></span></div>
    </div>
  </section>

  <section class="card card-pad stack">
    <h2><?= icon('qr') ?> <?= e(t('settings.s_badge')) ?></h2>
    <div class="form-grid">
      <div class="field"><label for="blogo"><?= e(t('settings.logo')) ?></label>
        <?php if ($s['company_logo'] !== '') : ?><div class="row"><img src="<?= e(url('logo') . '?v=' . urlencode($s['company_logo'])) ?>" alt="" style="height:44px;max-width:160px;object-fit:contain;border:1px solid var(--border);border-radius:10px;padding:4px;background:#fff"><label class="check"><input type="checkbox" name="remove_logo" value="1"> <?= e(t('settings.logo_remove')) ?></label></div><?php endif; ?>
        <input class="input" id="blogo" name="company_logo" type="file" accept="image/png,image/jpeg,image/webp"><span class="hint"><?= e(t('settings.logo_hint')) ?></span></div>
      <div class="field"><label for="bcol"><?= e(t('settings.badge_color')) ?></label><input class="input" id="bcol" name="badge_color" type="color" value="<?= e($s['badge_color']) ?>" style="max-width:120px"></div>
      <div class="field wide"><label for="bnote"><?= e(t('settings.badge_note')) ?></label><input class="input" id="bnote" name="badge_note" maxlength="160" value="<?= e($s['badge_note']) ?>" placeholder="<?= e(t('settings.badge_note_ph')) ?>"></div>
    </div>
  </section>

  <section class="card card-pad stack">
    <h2><?= icon('door') ?> <?= e(t('settings.s_gate')) ?></h2>
    <p class="muted" style="margin:0"><?= e(t('settings.gate_intro')) ?></p>
    <div class="form-grid">
      <div class="field wide"><label class="check"><input type="checkbox" name="gate_enabled" value="1"<?= $b('gate_enabled') ?>> <?= e(t('settings.gate_enabled')) ?></label></div>
      <div class="field wide"><label class="check"><input type="checkbox" name="gate_qr" value="1"<?= $b('gate_qr') ?>> <?= e(t('settings.gate_qr')) ?></label></div>
      <div class="field wide"><label class="check"><input type="checkbox" name="gate_face" value="1"<?= $b('gate_face') ?>> <?= e(t('settings.gate_face')) ?></label></div>
      <div class="field wide"><label class="check"><input type="checkbox" name="gate_hand" value="1"<?= $b('gate_hand') ?>> <?= e(t('settings.gate_hand')) ?></label><span class="hint"><?= e(t('settings.gate_hand_hint')) ?></span></div>
      <div class="field wide"><label for="glv"><?= e(t('settings.gate_liveness')) ?></label>
        <select class="input" id="glv" name="gate_liveness"><option value="1"<?= sel($s['gate_liveness'], '1') ?>><?= e(t('settings.gate_liveness_1')) ?></option><option value="2"<?= sel($s['gate_liveness'], '2') ?>><?= e(t('settings.gate_liveness_2')) ?></option><option value="0"<?= sel($s['gate_liveness'], '0') ?>><?= e(t('settings.gate_liveness_0')) ?></option></select>
        <span class="hint"><?= e(t('settings.gate_liveness_hint')) ?></span></div>
      <div class="field wide"><label class="check"><input type="checkbox" name="gate_speak" value="1"<?= $b('gate_speak') ?>> <?= e(t('settings.gate_speak')) ?></label></div>
      <div class="field wide"><label class="check"><input type="checkbox" name="gate_photo" value="1"<?= $b('gate_photo') ?>> <?= e(t('settings.gate_photo')) ?></label><span class="hint"><?= e(t('settings.gate_photo_hint')) ?></span></div>
      <div class="field"><label for="gfd"><?= e(t('settings.gate_face_distance')) ?></label><input class="input num" id="gfd" name="gate_face_distance" type="number" min="0.30" max="0.60" step="0.01" value="<?= e($s['gate_face_distance']) ?>" dir="ltr"><span class="hint"><?= e(t('settings.gate_face_distance_hint')) ?></span></div>
    </div>
  </section>

  <section class="card card-pad stack">
    <h2><?= icon('user') ?> <?= e(t('settings.s_portal')) ?></h2>
    <p class="muted" style="margin:0"><?= e(t('settings.portal_intro')) ?></p>
    <div class="form-grid">
      <div class="field wide"><label class="check"><input type="checkbox" name="portal_enabled" value="1"<?= $b('portal_enabled') ?>> <?= e(t('settings.portal_enabled')) ?></label></div>
      <div class="field wide"><label for="pnets"><?= e(t('settings.portal_nets')) ?></label><textarea class="input" id="pnets" name="portal_allowed_nets" dir="ltr" placeholder="192.168.1.0/24"><?= e($s['portal_allowed_nets']) ?></textarea><span class="hint"><?= e(t('settings.portal_nets_hint')) ?></span></div>
      <div class="field"><label for="ald"><?= e(t('settings.annual_leave')) ?></label><input class="input num" id="ald" name="annual_leave_days" type="number" min="0" max="366" value="<?= (int) $s['annual_leave_days'] ?>"><span class="hint"><?= e(t('settings.annual_leave_hint')) ?></span></div>
    </div>
  </section>

  <section class="card card-pad stack">
    <h2><?= icon('device') ?> <?= e(t('settings.s_devices')) ?></h2>
    <label class="check"><input type="checkbox" name="auto_approve_devices" value="1"<?= $b('auto_approve_devices') ?>> <?= e(t('settings.auto_approve')) ?></label>
    <span class="hint muted"><?= e(t('settings.auto_approve_hint')) ?></span>
  </section>

  <div class="row end"><button class="btn primary" type="submit"><?= icon('check') ?> <?= e(t('common.save')) ?></button></div>
</form>
