<?php /** @var array $rows @var int $page @var int $pages @var string $action */ ?>
<div class="page-head">
  <div class="grow"><h1><?= e(t('nav.audit')) ?></h1><p><?= e(t('audit.intro')) ?></p></div>
  <form method="get" action="<?= e(url('audit')) ?>" class="row"><input class="input" name="action" value="<?= e($action) ?>" placeholder="<?= e(t('audit.filter_ph')) ?>" style="width:220px" dir="ltr"><button class="btn" type="submit"><?= icon('search') ?></button></form>
</div>
<div class="card"><div class="table-wrap">
<?php if (!$rows) : ?><div class="empty"><?= e(t('common.nothing')) ?></div><?php else : ?>
<table class="table">
  <thead><tr><th><?= e(t('punches.when')) ?></th><th><?= e(t('audit.who')) ?></th><th><?= e(t('audit.action')) ?></th><th><?= e(t('punches.details')) ?></th><th>IP</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r) : ?>
    <tr>
      <td class="nowrap num"><?= e(fmt_dt($r['created_at'])) ?></td>
      <td><?= e($r['username'] ?? '-') ?></td>
      <td><span class="badge primary num" dir="ltr"><?= e($r['action']) ?></span> <?= $r['entity'] ? '<small class="muted num">' . e($r['entity'] . ($r['entity_id'] !== null ? ' #' . $r['entity_id'] : '')) . '</small>' : '' ?></td>
      <td><small class="muted num" dir="ltr" style="word-break:break-word"><?= e($r['details'] ?? '') ?></small></td>
      <td class="num"><small class="muted"><?= e($r['ip'] ?? '') ?></small></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
</div></div>
<?php if ($pages > 1) : ?>
<div class="row" style="margin-top:14px;justify-content:center">
  <?php if ($page > 1) : ?><a class="btn" href="<?= e(url('audit?page=' . ($page - 1) . '&action=' . rawurlencode($action))) ?>"><?= icon('chev-left', 'flip') ?></a><?php endif; ?>
  <span class="num"><?= (int) $page ?> / <?= (int) $pages ?></span>
  <?php if ($page < $pages) : ?><a class="btn" href="<?= e(url('audit?page=' . ($page + 1) . '&action=' . rawurlencode($action))) ?>"><?= icon('chev-right', 'flip') ?></a><?php endif; ?>
</div>
<?php endif; ?>
