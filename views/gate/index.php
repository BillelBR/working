<?php /** @var string $company @var array $strings @var string $lang @var string $speech @var array $recent @var array $cfg @var bool $canManage @var bool $isGuard */
use App\Core\Csrf;
use App\Core\I18n;

$conf = [
    'punch' => url('gate/punch'), 'csrf' => Csrf::token(), 'lang' => $lang, 'speech' => $speech, 's' => $strings, 'flags' => $cfg,
    'vendor' => url('assets/vendor/'), 'audio' => url('assets/audio/' . $lang . '/'), 'now' => time() * 1000, 'tz' => (int) date('Z'),
];
$back = '/' . ltrim(substr(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', strlen(base_path())), '/');
?>
<div class="gate" id="gate" data-cfg="<?= e(json_encode($conf, JSON_UNESCAPED_UNICODE)) ?>" data-state="boot">
  <header class="gate-top">
    <span class="brand"><span class="brand-mark"><?= icon('door') ?></span><span><?= e($company) ?><small class="muted"><?= e(t('gate.title')) ?></small></span></span>
    <span class="spacer"></span>
    <span class="lang-switch">
      <?php foreach (I18n::LANGS as $code => $name) : ?>
        <a href="<?= e(url('lang?l=' . $code . '&back=' . rawurlencode($back))) ?>" class="<?= I18n::lang() === $code ? 'on' : '' ?>" lang="<?= e($code) ?>" data-short="<?= e(strtoupper($code)) ?>"><?= e($name) ?></a>
      <?php endforeach; ?>
    </span>
    <select class="input gate-select" id="g-camera" aria-label="<?= e($strings['camera']) ?>" title="<?= e($strings['camera']) ?>" hidden></select>
    <button type="button" class="btn icon-only ghost" id="g-voice" title="<?= e($strings['test_voice']) ?>" aria-label="<?= e($strings['test_voice']) ?>"><?= icon('volume') ?></button>
    <button type="button" class="btn icon-only ghost" id="g-full" title="<?= e($strings['fullscreen']) ?>" aria-label="<?= e($strings['fullscreen']) ?>"><?= icon('expand') ?></button>
    <?php if ($canManage) : ?><a class="btn icon-only ghost" href="<?= e(url('')) ?>" title="<?= e(t('nav.dashboard')) ?>" aria-label="<?= e(t('nav.dashboard')) ?>"><?= icon('dashboard') ?></a><?php endif; ?>
    <form method="post" action="<?= e(url('logout')) ?>"><?= csrf_field() ?><button class="btn icon-only ghost" title="<?= e(t('auth.logout')) ?>" aria-label="<?= e(t('auth.logout')) ?>"><?= icon('logout') ?></button></form>
  </header>

  <main class="gate-main">
    <section class="gate-cam" id="g-cam" data-active="0">
      <video id="g-video" autoplay muted playsinline></video>
      <canvas id="g-overlay" aria-hidden="true"></canvas>
      <div class="gate-frame" aria-hidden="true"></div>
      <div class="gate-badge" id="g-state" role="status" aria-live="polite"><span class="dot"></span><span id="g-state-text"><?= e($strings['loading']) ?></span></div>
      <div class="gate-hint" id="g-hint" hidden></div>
    </section>

    <aside class="gate-side">
      <div class="gate-clock card">
        <div class="clock-time" id="g-time"><?= e(date('H:i:s')) ?></div>
        <div class="clock-date"><?= e(weekday_name((int) date('w'))) ?> <span class="num"><?= e(fmt_date(date('Y-m-d'))) ?></span></div>
      </div>

      <div class="gate-result card" id="g-result" data-kind="idle" aria-live="assertive">
        <div class="gate-result-icon" id="g-result-icon"><?= icon('door') ?></div>
        <div class="gate-result-title" id="g-result-title"><?= e($strings['idle']) ?></div>
        <div class="gate-result-sub" id="g-result-sub"></div>
      </div>

      <div class="gate-methods card">
        <?php if ($cfg['qr']) : ?><span class="gate-chip" data-m="qr"><?= icon('qr') ?> <?= e($strings['qr']) ?></span><?php endif; ?>
        <?php if ($cfg['face']) : ?><span class="gate-chip" data-m="face"><?= icon('face') ?> <?= e($strings['face']) ?></span><?php endif; ?>
        <?php if ($cfg['hand']) : ?><span class="gate-chip" data-m="hand"><?= icon('hand') ?> <?= e($strings['hand']) ?></span><?php endif; ?>
        <div class="gate-mode" role="group" aria-label="mode">
          <button type="button" class="on" data-mode="auto"><?= e($strings['mode_auto']) ?></button>
          <button type="button" data-mode="in"><?= e($strings['mode_in']) ?></button>
          <button type="button" data-mode="out"><?= e($strings['mode_out']) ?></button>
        </div>
      </div>

      <div class="card gate-recent">
        <h3><?= e($strings['recent']) ?></h3>
        <ul class="feed" id="g-recent">
          <?php foreach ($recent as $r) : ?>
            <li data-dir="<?= e($r['direction']) ?>"><span class="time num"><?= e(substr($r['punched_at'], 11, 5)) ?></span><span style="flex:1"><?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?></span><span class="badge <?= $r['direction'] === 'in' ? 'ok' : 'info' ?>"><?= e($strings[$r['direction'] === 'in' ? 'in' : 'out']) ?></span></li>
          <?php endforeach; ?>
          <?php if (!$recent) : ?><li class="muted" id="g-recent-empty"><?= e($strings['nobody']) ?></li><?php endif; ?>
        </ul>
      </div>
    </aside>
  </main>

  <div class="gate-start" id="g-start">
    <div class="card gate-start-box">
      <span class="brand-mark big"><?= icon('door') ?></span>
      <h1><?= e(t('gate.title')) ?></h1>
      <p class="muted"><?= e($strings['start_hint']) ?></p>
      <?php if (!$cfg['enabled']) : ?><div class="flash err"><?= icon('alert') ?><span><?= e($strings['disabled']) ?></span></div><?php endif; ?>
      <button type="button" class="btn primary" id="g-go" style="min-height:54px;font-size:1.1rem"<?= $cfg['enabled'] ? '' : ' disabled' ?>><?= icon('camera') ?> <?= e($strings['start']) ?></button>
      <p class="gate-start-msg" id="g-start-msg" role="alert" hidden></p>
    </div>
  </div>
</div>

<script src="<?= e(asset('vendor/jsQR.js')) ?>"></script>
<?php if ($cfg['face']) : ?><script src="<?= e(asset('vendor/faceapi/face-api.js')) ?>"></script><?php endif; ?>
<script src="<?= e(asset('js/biometrics.js')) ?>"></script>
<script src="<?= e(asset('js/gate.js')) ?>"></script>
