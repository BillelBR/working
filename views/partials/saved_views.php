<?php
/** Saved filters of the list: a menu of the person's filters and a button to keep the current ones. Needs $svPage (attendance, employees, punches, payroll, gatelog). */
use App\Controllers\ViewsController;

$sv = ViewsController::forPage($svPage);
$svId = 'dlg-sv-' . $svPage;
$svOn = null;
foreach ($sv['views'] as $v) {
    if ($v['on']) {
        $svOn = $v;
    }
}
?>
<details class="sv">
  <summary class="btn<?= $svOn ? ' on' : '' ?>"><?= icon('bookmark') ?> <span><?= e($svOn ? $svOn['name'] : t('views.title')) ?></span><?php if ($sv['views']) : ?><b class="tab-n"><?= count($sv['views']) ?></b><?php endif; ?></summary>
  <div class="sv-pop">
    <?php if ($sv['views']) : foreach ($sv['views'] as $v) : ?>
      <div class="sv-row<?= $v['on'] ? ' on' : '' ?>">
        <a href="<?= e(url($sv['path'] . ($v['query'] !== '' ? '?' . $v['query'] : ''))) ?>"><?= icon('bookmark') ?> <span><?= e($v['name']) ?></span></a>
        <form method="post" action="<?= e(url('views/delete')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
          <button class="btn sm icon-only ghost" title="<?= e(t('common.delete')) ?>" aria-label="<?= e(t('common.delete')) ?> <?= e($v['name']) ?>"><?= icon('x') ?></button></form>
      </div>
    <?php endforeach; else : ?>
      <p class="muted sv-none"><?= e(t('views.none')) ?></p>
    <?php endif; ?>
    <button type="button" class="btn sm primary sv-add" data-dialog="<?= e($svId) ?>"><?= icon('plus') ?> <?= e(t('views.save_current')) ?></button>
  </div>
</details>
<dialog id="<?= e($svId) ?>">
  <form method="post" action="<?= e(url('views/save')) ?>">
    <?= csrf_field() ?><input type="hidden" name="page" value="<?= e($svPage) ?>"><input type="hidden" name="query" value="<?= e((string) ($_SERVER['QUERY_STRING'] ?? '')) ?>">
    <div class="dlg-head"><h2><?= e(t('views.save_current')) ?></h2><button type="button" class="btn icon-only ghost" data-close aria-label="<?= e(t('common.close')) ?>"><?= icon('x') ?></button></div>
    <div class="dlg-body stack">
      <p class="muted" style="margin:0"><?= e(t('views.hint')) ?></p>
      <div class="field"><label for="<?= e($svId) ?>-n"><?= e(t('views.name')) ?></label><input class="input" id="<?= e($svId) ?>-n" name="name" maxlength="60" required placeholder="<?= e(t('views.name_ph')) ?>"></div>
      <label class="check"><input type="checkbox" name="keep_dates" value="1"> <?= e(t('views.keep_dates')) ?></label>
    </div>
    <div class="dlg-foot"><button type="button" class="btn" data-close><?= e(t('common.cancel')) ?></button><button class="btn primary" type="submit"><?= e(t('common.save')) ?></button></div>
  </form>
</dialog>
