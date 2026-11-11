<?php /** @var array $e @var string $payload @var bool $facesLive @var bool $handsLive @var int $faces @var int $hands @var string $handSide @var array $strings @var bool $handOn */
use App\Core\Csrf;

$conf = [
    'save' => url('employees/biometrics/save'), 'csrf' => Csrf::token(), 'employee' => (int) $e['id'], 'vendor' => url('assets/vendor/'), 'hand' => $handOn,
    's' => $strings + [
        'e_start' => t('gate.e_start'), 'e_face_go' => t('gate.e_face_go'), 'e_hand_go' => t('gate.e_hand_go'), 'e_turn' => t('gate.e_turn'), 'e_straight' => t('gate.e_straight'),
        'e_closer' => t('gate.e_closer'), 'e_steady' => t('gate.e_steady'), 'e_palm' => t('gate.e_palm'), 'e_saving' => t('gate.e_saving'), 'e_consent' => t('gate.err_consent'),
        'e_sample' => t('gate.e_sample'), 'e_notlive' => t('gate.e_notlive'), 'e_live_badge' => t('gate.e_live_badge'), 'e_noface' => t('gate.e_noface'),
    ],
];
?>
<div class="page-head">
  <div class="person grow"><?= avatar($e) ?><div><h1><?= e(t('gate.enroll_title')) ?></h1><p><?= e(person_name($e)) ?> · <span class="num">#<?= e($e['code']) ?></span></p></div></div>
  <a class="btn" href="<?= e(url('employees/view?id=' . (int) $e['id'])) ?>"><?= icon('chev-left', 'flip') ?> <?= e(t('common.back')) ?></a>
</div>

<div class="grid cols-2" style="margin-bottom:16px" id="enroll" data-cfg="<?= e(json_encode($conf, JSON_UNESCAPED_UNICODE)) ?>">
  <section class="card card-pad stack">
    <h2><?= icon('camera') ?> <?= e(t('gate.e_camera')) ?></h2>
    <label class="check"><input type="checkbox" id="e-consent"> <span><?= e(t('gate.e_consent_text')) ?></span></label>
    <div class="enroll-cam"><video id="e-video" autoplay muted playsinline></video><canvas id="e-overlay" aria-hidden="true"></canvas></div>
    <div class="row">
      <button type="button" class="btn" id="e-open"><?= icon('camera') ?> <?= e(t('gate.e_start')) ?></button>
      <button type="button" class="btn primary" id="e-face" disabled><?= icon('face') ?> <?= e(t('gate.e_face_go')) ?></button>
      <?php if ($handOn) : ?><button type="button" class="btn primary" id="e-hand" disabled><?= icon('hand') ?> <?= e(t('gate.e_hand_go')) ?></button><?php endif; ?>
    </div>
    <div class="enroll-dots" id="e-dots" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div>
    <div class="flash" id="e-msg" role="status" hidden></div>
    <a class="btn primary" id="e-next" href="<?= e(url('employees/welcome?id=' . (int) $e['id'])) ?>" hidden><?= icon('check') ?> <?= e(t('welcome.back_to_list')) ?></a>
  </section>

  <section class="card card-pad stack">
    <h2><?= icon('shield') ?> <?= e(t('gate.e_saved')) ?></h2>
    <dl class="kv">
      <dt><?= icon('face') ?> <?= e(t('gate.s_face')) ?></dt><dd id="e-faces"><?= $faces > 0 ? badge('ok', t('gate.e_samples', ['n' => $faces])) . ' ' . ($facesLive ? badge('primary', t('gate.e_live_badge')) : badge('warn', t('gate.e_not_verified'))) : badge('', t('gate.e_none')) ?></dd>
      <?php if ($handOn || $hands > 0) : ?><dt><?= icon('hand') ?> <?= e(t('gate.s_hand')) ?></dt><dd id="e-hands"><?= $hands > 0 ? badge('ok', t('gate.e_samples', ['n' => $hands]) . ($handSide !== '' ? ' · ' . t('gate.side_' . $handSide) : '')) . ' ' . ($handsLive ? badge('primary', t('gate.e_live_badge')) : badge('warn', t('gate.e_not_verified'))) : badge('', t('gate.e_none')) ?></dd><?php endif; ?>
    </dl>
    <p class="muted" style="margin:0"><small><?= icon('info') ?> <?= e(t('gate.e_privacy')) ?></small></p>
    <?php if ($faces + $hands > 0) : ?>
    <form method="post" action="<?= e(url('employees/biometrics/delete')) ?>" data-confirm="<?= e(t('gate.e_confirm_delete')) ?>">
      <?= csrf_field() ?><input type="hidden" name="employee_id" value="<?= (int) $e['id'] ?>"><input type="hidden" name="kind" value="all">
      <button class="btn danger" type="submit"><?= icon('trash') ?> <?= e(t('gate.e_delete')) ?></button>
    </form>
    <?php endif; ?>

    <hr style="border:0;border-top:1px solid var(--border);width:100%">
    <h2><?= icon('qr') ?> <?= e(t('gate.s_qr')) ?></h2>
    <div class="row">
      <div class="badge-card" style="width:190px"><div class="qr" id="e-qr" data-payload="<?= e($payload) ?>"></div><small class="num"><?= e($e['code']) ?></small></div>
      <div class="stack" style="flex:1;min-width:180px">
        <a class="btn" href="<?= e(url('employees/badges?ids=' . (int) $e['id'])) ?>" target="_blank" rel="noopener"><?= icon('print') ?> <?= e(t('gate.e_print_badge')) ?></a>
        <form method="post" action="<?= e(url('employees/badge/reissue')) ?>" data-confirm="<?= e(t('gate.e_confirm_reissue')) ?>">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $e['id'] ?>">
          <button class="btn danger" type="submit"><?= e(t('gate.e_reissue')) ?></button>
        </form>
        <small class="muted"><?= e(t('gate.e_reissue_hint')) ?></small>
      </div>
    </div>
  </section>
</div>

<script src="<?= e(asset('vendor/qrcode.js')) ?>"></script>
<script src="<?= e(asset('vendor/faceapi/face-api.js')) ?>"></script>
<script src="<?= e(asset('js/biometrics.js')) ?>"></script>
<script src="<?= e(asset('js/enroll.js')) ?>"></script>
