<?php /** @var int $year @var array $rows */ ?>
<div class="page-head">
  <div class="grow"><h1><?= e(t('nav.holidays')) ?></h1><p><?= e(t('holidays.intro')) ?></p></div>
  <a class="btn icon-only" href="<?= e(url('holidays?year=' . ($year - 1))) ?>" aria-label="<?= e(t('common.previous')) ?>"><?= icon('chev-left', 'flip') ?></a>
  <b class="num"><?= (int) $year ?></b>
  <a class="btn icon-only" href="<?= e(url('holidays?year=' . ($year + 1))) ?>" aria-label="<?= e(t('common.next')) ?>"><?= icon('chev-right', 'flip') ?></a>
  <form method="post" action="<?= e(url('holidays/save')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="seed"><input type="hidden" name="year" value="<?= (int) $year ?>"><button class="btn" type="submit"><?= icon('flag') ?> <?= e(t('holidays.seed')) ?></button></form>
  <button type="button" class="btn primary" data-dialog="dlg-holiday"><?= icon('plus') ?> <?= e(t('common.add')) ?></button>
</div>
<?php
$hol = [];
foreach ($rows as $h) { $hol[$h['holiday_date']] = $h['name']; }
$today = date('Y-m-d');
?>
<div class="cal-legend"><span><i style="background:var(--primary)"></i><?= e(t('holidays.legend_hol')) ?></span><span><i style="background:color-mix(in srgb,var(--bad-soft) 80%,transparent);box-shadow:inset 0 0 0 1px var(--border)"></i><?= e(t('holidays.legend_we')) ?></span><span><i style="box-shadow:inset 0 0 0 2px var(--primary)"></i><?= e(t('holidays.legend_today')) ?></span></div>
<div class="year-cal" aria-label="<?= e(t('holidays.calendar')) ?>">
<?php for ($m = 1; $m <= 12; $m++) :
    $first = mktime(0, 0, 0, $m, 1, $year);
    $lead = (int) date('w', $first);
    $len = (int) date('t', $first);
    $count = 0;
    for ($d = 1; $d <= $len; $d++) { if (isset($hol[sprintf('%04d-%02d-%02d', $year, $m, $d)])) { $count++; } }
?>
  <section class="card mcal">
    <h3><?= e(t('month.' . $m)) ?><?= $count ? '<small>' . e(t('holidays.n_days', ['n' => $count])) . '</small>' : '' ?></h3>
    <div class="mcal-grid">
      <?php for ($w = 0; $w < 7; $w++) : ?><span class="wd<?= $w >= 5 ? ' we' : '' ?>"><?= e(t('wd.s.' . $w)) ?></span><?php endfor; ?>
      <?php for ($b = 0; $b < $lead; $b++) : ?><span class="d blank"></span><?php endfor; ?>
      <?php for ($d = 1; $d <= $len; $d++) :
          $iso = sprintf('%04d-%02d-%02d', $year, $m, $d);
          $dow = ($lead + $d - 1) % 7;
          $cls = 'd' . (isset($hol[$iso]) ? ' hol' : ($dow === 5 || $dow === 6 ? ' we' : '')) . ($iso === $today ? ' today' : '');
      ?><span class="<?= $cls ?>"<?= isset($hol[$iso]) ? ' title="' . e($hol[$iso]) . '"' : '' ?>><?= $d ?></span><?php endfor; ?>
    </div>
  </section>
<?php endfor; ?>
</div>
<div class="card"><div class="table-wrap">
<?php if (!$rows) : ?><div class="empty"><?= e(t('holidays.none')) ?></div><?php else : ?>
<table class="table">
  <thead><tr><th><?= e(t('common.date')) ?></th><th></th><th><?= e(t('holidays.name')) ?></th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $h) : ?>
    <tr><td class="num"><?= e(fmt_date($h['holiday_date'])) ?></td><td><?= e(weekday_name((int) date('w', strtotime($h['holiday_date'])))) ?></td><td><b><?= e($h['name']) ?></b></td>
      <td class="actions"><form method="post" action="<?= e(url('holidays/delete')) ?>" style="display:inline" data-confirm="<?= e(t('common.confirm_delete')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $h['id'] ?>"><button class="btn sm danger" type="submit" aria-label="<?= e(t('common.delete')) ?>"><?= icon('trash') ?></button></form></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
</div></div>
<p class="muted" style="margin-top:12px"><?= icon('info') ?> <?= e(t('holidays.islamic_hint')) ?></p>

<dialog id="dlg-holiday">
  <form method="post" action="<?= e(url('holidays/save')) ?>">
    <?= csrf_field() ?>
    <div class="dlg-head"><h2><?= e(t('holidays.add')) ?></h2><button type="button" class="btn icon-only ghost" data-close aria-label="<?= e(t('common.close')) ?>"><?= icon('x') ?></button></div>
    <div class="dlg-body stack">
      <div class="form-grid">
        <div class="field wide"><label for="h-name"><?= e(t('holidays.name')) ?></label><input class="input" id="h-name" name="name" required maxlength="120"></div>
        <div class="field"><label for="h-date"><?= e(t('holidays.date')) ?></label><input class="input" id="h-date" name="holiday_date" type="date" required value="<?= e($year . date('-m-d')) ?>"></div>
        <div class="field"><label for="h-end"><?= e(t('holidays.end')) ?></label><input class="input" id="h-end" name="end_date" type="date"><span class="hint"><?= e(t('holidays.end_hint')) ?></span></div>
      </div>
    </div>
    <div class="dlg-foot"><button type="button" class="btn" data-close><?= e(t('common.cancel')) ?></button><button class="btn primary" type="submit"><?= icon('check') ?> <?= e(t('common.save')) ?></button></div>
  </form>
</dialog>
