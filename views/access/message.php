<?php /** @var array $e @var ?string $pin @var string $text @var string $lang @var array $links @var bool $local @var string $base @var bool $portal */
use App\Core\I18n;
?>
<div class="page-head">
  <div class="person grow"><?= avatar($e) ?><div><h1><?= e(t('access.message_title')) ?></h1><p><?= e(person_name($e)) ?> · <span class="num">#<?= e($e['code']) ?></span></p></div></div>
  <a class="btn" href="<?= e(url('employees/access')) ?>"><?= icon('chev-left', 'flip') ?> <?= e(t('common.back')) ?></a>
</div>
<?php if ($local) : ?><div class="flash err"><?= icon('alert') ?><span><?= e(t('access.local_warning')) ?> <a href="<?= e(url('settings')) ?>"><?= e(t('nav.settings')) ?></a></span></div><?php endif; ?>
<?php if (!$portal) : ?><div class="flash err"><?= icon('alert') ?><span><?= e(t('access.portal_off')) ?></span></div><?php endif; ?>
<?php if ($pin === null) : ?>
  <div class="card card-pad stack"><p style="margin:0"><?= e(t('access.expired')) ?></p>
    <form method="post" action="<?= e(url('employees/access/send')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $e['id'] ?>"><button class="btn primary" type="submit"><?= icon('key') ?> <?= e(t('access.resend')) ?></button></form></div>
<?php else : ?>
<div class="grid cols-2">
  <section class="card card-pad stack">
    <h2><?= e(t('access.message_text')) ?></h2>
    <div class="tabs" style="margin:0">
      <?php foreach (I18n::LANGS as $code => $name) : ?><a href="<?= e(url('employees/access/message?id=' . (int) $e['id'] . '&lang=' . $code)) ?>" class="<?= $lang === $code ? 'on' : '' ?>"><?= e($name) ?></a><?php endforeach; ?>
    </div>
    <textarea class="input" id="msg" rows="10" readonly dir="<?= $lang === 'ar' ? 'rtl' : 'ltr' ?>" style="min-height:210px"><?= e($text) ?></textarea>
    <div class="row">
      <?php if ($links['wa']) : ?><a class="btn primary" href="<?= e($links['wa']) ?>" target="_blank" rel="noopener noreferrer"><?= icon('send') ?> <?= e(t('access.whatsapp')) ?></a><?php endif; ?>
      <?php if ($links['sms']) : ?><a class="btn" href="<?= e($links['sms']) ?>"><?= icon('phone') ?> <?= e(t('access.sms')) ?></a><?php endif; ?>
      <button type="button" class="btn" data-copy="msg"><?= icon('copy') ?> <?= e(t('access.copy')) ?></button>
    </div>
    <?php if (!$links['wa']) : ?><p class="muted" style="margin:0"><small><?= icon('info') ?> <?= e(t('access.no_phone')) ?></small></p><?php endif; ?>
  </section>
  <section class="card card-pad stack">
    <h2><?= icon('shield') ?> <?= e(t('access.good_to_know')) ?></h2>
    <ul class="steps">
      <li><?= e(t('access.note_once')) ?></li>
      <li><?= e(t('access.note_change', ['days' => \App\Services\AccessService::TEMP_DAYS])) ?></li>
      <li><?= e(t('access.note_wa')) ?></li>
      <li><?= e(t('access.note_pc')) ?></li>
    </ul>
  </section>
</div>
<?php endif; ?>
