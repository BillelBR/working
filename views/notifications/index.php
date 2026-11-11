<?php /** @var array $items @var int $seen */
$icons = ['bad' => 'alert', 'warn' => 'bell', 'info' => 'check'];
$new = count(array_filter($items, static fn (array $n): bool => $n['id'] > $seen));
?>
<div class="page-head">
  <div class="grow"><h1><?= e(t('notif.title')) ?></h1><p><?= e($new > 0 ? t('notif.new_n', ['n' => $new]) : t('notif.none_new')) ?></p></div>
  <button type="button" class="btn" data-notify-enable hidden><?= icon('bell') ?> <span data-notify-label><?= e(t('notif.desktop')) ?></span></button>
</div>
<p class="muted notif-hint" data-notify-hint hidden><?= e(t('notif.desktop_hint')) ?></p>

<div class="card">
<?php if (!$items) : ?><div class="empty"><?= e(t('notif.empty')) ?></div><?php else : ?>
  <ul class="notif-list">
  <?php $day = ''; foreach ($items as $n) :
      $d = substr($n['at'], 0, 10);
      if ($d !== $day) { $day = $d; ?><li class="notif-day"><?= e($d === date('Y-m-d') ? t('notif.today') : ($d === date('Y-m-d', strtotime('-1 day')) ? t('notif.yesterday') : fmt_date($d))) ?></li><?php } ?>
    <li class="notif <?= e($n['level']) ?><?= $n['id'] > $seen ? ' unread' : '' ?>">
      <span class="notif-ic"><?= icon($icons[$n['level']] ?? 'bell') ?></span>
      <span class="notif-body"><b><?= e($n['text']) ?></b><small class="muted num"><?= e(fmt_time($n['at'])) ?></small></span>
      <?php if ($n['link'] !== '') : ?><a class="btn sm" href="<?= e(url($n['link'])) ?>"><?= e(t('notif.open')) ?></a><?php endif; ?>
    </li>
  <?php endforeach; ?>
  </ul>
<?php endif; ?>
</div>
