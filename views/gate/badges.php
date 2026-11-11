<?php /** @var array $rows @var string $company @var bool $one */ ?>
<div class="toolbar-print no-print">
  <button type="button" class="btn primary" data-print><?= icon('print') ?> <?= e(t('common.print')) ?></button>
  <a class="btn" href="<?= e(url('employees')) ?>"><?= e(t('common.back')) ?></a>
</div>
<?php if (!$rows) : ?><div class="card card-pad empty"><?= e(t('common.nothing')) ?></div><?php endif; ?>
<div class="badge-sheet">
  <?php foreach ($rows as $r) : ?>
    <div class="badge-card">
      <small><?= e($company) ?></small>
      <b><?= e(person_name($r)) ?></b>
      <small><?= e(trim(($r['position'] ?? '') . ' · ' . ($r['dept'] ?? ''), ' ·')) ?></small>
      <div class="qr" data-badge="<?= e($r['payload']) ?>"></div>
      <small class="num">#<?= e($r['code']) ?></small>
    </div>
  <?php endforeach; ?>
</div>
<script src="<?= e(asset('vendor/qrcode.js')) ?>"></script>
<script src="<?= e(asset('js/badges.js')) ?>"></script>
