<?php /** @var int $code @var string $message */ ?>
<div class="plain-box">
  <div class="card" style="text-align:center">
    <div style="font-size:3.5rem;font-weight:800;color:var(--primary)" class="num"><?= (int) $code ?></div>
    <p><?= e($message) ?></p>
    <a class="btn primary" href="<?= e(url('')) ?>"><?= e(t('error.home')) ?></a>
  </div>
</div>
