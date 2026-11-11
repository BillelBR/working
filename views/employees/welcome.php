<?php /** @var array $e @var array $face @var array $hand @var bool $handOn @var bool $faceOn @var bool $qrOn @var bool $recentPin @var bool $portal */
$steps = [];
$steps[] = ['key' => 'access', 'icon' => 'send', 'done' => (bool) $e['pin_hash'], 'title' => t('welcome.step_access'),
    'state' => !$e['pin_hash'] ? t('access.none') : ($e['pin_temp'] ? t('access.waiting', ['date' => fmt_date(substr($e['pin_temp'], 0, 10))]) : t('access.active')), 'off' => !$portal ? t('access.portal_off') : ''];
if ($faceOn) {
    $steps[] = ['key' => 'face', 'icon' => 'face', 'done' => (int) $face['n'] > 0 && (int) $face['live'] === 1, 'title' => t('welcome.step_face'),
        'state' => (int) $face['n'] === 0 ? t('gate.e_none') : t('gate.e_samples', ['n' => (int) $face['n']]) . ' · ' . ((int) $face['live'] === 1 ? t('gate.e_live_badge') : t('gate.e_not_verified')), 'off' => ''];
}
if ($handOn) {
    $steps[] = ['key' => 'hand', 'icon' => 'hand', 'done' => (int) $hand['n'] > 0 && (int) $hand['live'] === 1, 'title' => t('welcome.step_hand'),
        'state' => (int) $hand['n'] === 0 ? t('gate.e_none') : t('gate.e_samples', ['n' => (int) $hand['n']]) . ' · ' . ((int) $hand['live'] === 1 ? t('gate.e_live_badge') : t('gate.e_not_verified')), 'off' => ''];
}
if ($qrOn) {
    $steps[] = ['key' => 'badge', 'icon' => 'qr', 'done' => $e['badge_printed_at'] !== null, 'title' => t('welcome.step_badge'),
        'state' => $e['badge_printed_at'] !== null ? t('gate.b_printed_on', ['date' => fmt_date(substr($e['badge_printed_at'], 0, 10))]) : t('gate.b_new'), 'off' => ''];
}
$doneN = count(array_filter($steps, static fn (array $s): bool => $s['done']));
?>
<div class="page-head">
  <div class="person grow"><?= avatar($e) ?><div><h1><?= e(t('welcome.title', ['name' => person_name($e)])) ?></h1><p><?= e(t('welcome.intro')) ?></p></div></div>
  <a class="btn primary" href="<?= e(url('employees/view?id=' . (int) $e['id'])) ?>"><?= icon('check') ?> <?= e(t('welcome.finish')) ?></a>
</div>
<div class="card card-pad stack" style="margin-bottom:16px">
  <div class="row" style="justify-content:space-between"><b><?= e(t('welcome.progress', ['n' => $doneN, 't' => count($steps)])) ?></b><span class="muted"><small><?= e(t('welcome.later')) ?></small></span></div>
  <div class="progress" aria-hidden="true"><i style="width:<?= (int) round($doneN / max(1, count($steps)) * 100) ?>%"></i></div>
</div>
<div class="stack">
  <?php foreach ($steps as $i => $st) : ?>
  <section class="card card-pad step <?= $st['done'] ? 'done' : '' ?>">
    <span class="step-no"><?= $st['done'] ? icon('check') : (int) ($i + 1) ?></span>
    <div class="step-body">
      <h2><?= icon($st['icon']) ?> <?= e($st['title']) ?></h2>
      <p class="muted" style="margin:2px 0 0"><?= e($st['state']) ?></p>
      <?php if ($st['off'] !== '') : ?><p class="muted" style="margin:4px 0 0"><small><?= icon('alert') ?> <?= e($st['off']) ?></small></p><?php endif; ?>
    </div>
    <div class="step-act">
      <?php if ($st['key'] === 'access') : ?>
        <?php if ($recentPin) : ?>
          <a class="btn primary" href="<?= e(url('employees/access/message?id=' . (int) $e['id'])) ?>"><?= icon('send') ?> <?= e(t('welcome.open_message')) ?></a>
        <?php else : ?>
          <form method="post" action="<?= e(url('employees/access/send')) ?>"<?= $e['pin_hash'] ? ' data-confirm="' . e(t('access.confirm_new')) . '"' : '' ?>><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $e['id'] ?>">
            <button class="btn <?= $st['done'] ? '' : 'primary' ?>" type="submit"><?= icon('key') ?> <?= e(t($e['pin_hash'] ? 'access.resend' : 'access.create')) ?></button></form>
        <?php endif; ?>
      <?php elseif ($st['key'] === 'badge') : ?>
        <a class="btn <?= $st['done'] ? '' : 'primary' ?>" href="<?= e(url('employees/badges?ids=' . (int) $e['id'])) ?>" target="_blank" rel="noopener"><?= icon('print') ?> <?= e(t('welcome.print')) ?></a>
      <?php else : ?>
        <a class="btn <?= $st['done'] ? '' : 'primary' ?>" href="<?= e(url('employees/biometrics?id=' . (int) $e['id'])) ?>"><?= icon('camera') ?> <?= e(t('welcome.record')) ?></a>
      <?php endif; ?>
    </div>
  </section>
  <?php endforeach; ?>
</div>
