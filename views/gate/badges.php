<?php /** @var array $rows @var array $all @var ?array $picked @var string $fmt @var string $layout @var bool $back @var int $dep @var array $departments @var array $pages @var int $cols @var string $company @var string $logo @var string $color @var string $note @var string $show @var int $skip @var int $cap @var int $sheets @var int $free @var int $fillCount @var string $fillUrl */
$size = $fmt === 'card' ? ['85.6mm', '54mm'] : ['54mm', '86mm'];
$mark = static fn (): string => $logo !== '' ? '<img src="' . e($logo) . '" alt="">' : icon('clock');
$front = static function (array $r) use ($fmt, $company, $mark): string {
    $init = mb_strtoupper(mb_substr($r['first_name'], 0, 1) . mb_substr($r['last_name'], 0, 1));
    $hue = abs(crc32((string) $r['code'])) % 360;
    return '<article class="bc ' . $fmt . ' front">'
        . '<header class="bc-band"><span class="bc-logo">' . $mark() . '</span><b class="bc-co" dir="auto">' . e($company) . '</b><span class="bc-tag">' . e(t('gate.b_id')) . '</span></header>'
        . '<div class="bc-id"><span class="bc-av" style="background:hsl(' . $hue . ' 48% 42%)">' . e($init) . '</span>'
        . '<div class="bc-who"><b class="bc-name" dir="auto">' . e(person_name($r)) . '</b>'
        . ($r['position'] ? '<span class="bc-role" dir="auto">' . e($r['position']) . '</span>' : '')
        . ($r['dept'] ? '<span class="bc-dep" dir="auto">' . e($r['dept']) . '</span>' : '') . '</div></div>'
        . '<div class="bc-qrbox"><div class="bc-qr" data-badge="' . e($r['payload']) . '"></div><small>' . e(t('gate.b_scan')) . '</small></div>'
        . '<footer class="bc-foot"><span class="num">N° ' . e($r['code']) . '</span></footer></article>';
};
$backSide = static function () use ($fmt, $company, $note, $mark): string {
    return '<article class="bc ' . $fmt . ' back"><div class="bc-backin"><span class="bc-logo big">' . $mark() . '</span><b dir="auto">' . e($company) . '</b>'
        . '<p dir="auto">' . e($note !== '' ? $note : t('gate.b_property', ['company' => $company])) . '</p><small>' . e(t('gate.b_hint_back')) . '</small></div></article>';
};
$pageCss = $layout === 'sheet' ? '@page { size: A4; margin: 8mm; }' : '@page { size: ' . $size[0] . ' ' . $size[1] . '; margin: 0; }';
?>
<style><?= $pageCss ?></style>
<div class="page-head no-print">
  <div class="grow"><h1><?= e(t('gate.badges_title')) ?></h1><p><?= e(t('gate.b_intro')) ?></p></div>
  <button type="button" class="btn primary" data-print<?= $rows ? '' : ' disabled' ?>><?= icon('print') ?> <?= e(t('gate.b_print')) ?></button>
</div>

<form method="get" action="<?= e(url('employees/badges')) ?>" class="card card-pad stack no-print" id="badge-form">
  <div class="form-grid">
    <div class="field"><label for="b-fmt"><?= e(t('gate.b_format')) ?></label>
      <select class="input" id="b-fmt" name="fmt" data-autosubmit><option value="card"<?= sel($fmt, 'card') ?>><?= e(t('gate.b_card')) ?></option><option value="badge"<?= sel($fmt, 'badge') ?>><?= e(t('gate.b_badge')) ?></option></select></div>
    <div class="field"><label for="b-lay"><?= e(t('gate.b_layout')) ?></label>
      <select class="input" id="b-lay" name="layout" data-autosubmit><option value="sheet"<?= sel($layout, 'sheet') ?>><?= e(t('gate.b_sheet')) ?></option><option value="single"<?= sel($layout, 'single') ?>><?= e(t('gate.b_single')) ?></option></select></div>
    <div class="field"><label for="b-dep"><?= e(t('employees.department')) ?></label>
      <select class="input" id="b-dep" name="dep" data-reset-sel><option value="0"><?= e(t('common.all')) ?></option><?php foreach ($departments as $d) : ?><option value="<?= (int) $d['id'] ?>"<?= sel($dep, $d['id']) ?>><?= e($d['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="b-show"><?= e(t('gate.b_show')) ?></label>
      <select class="input" id="b-show" name="show" data-reset-sel><option value="all"<?= sel($show, 'all') ?>><?= e(t('common.all')) ?></option><option value="new"<?= sel($show, 'new') ?>><?= e(t('gate.b_show_new')) ?></option></select></div>
    <?php if ($layout === 'sheet') : ?><div class="field"><label for="b-skip"><?= e(t('gate.b_skip')) ?></label>
      <select class="input" id="b-skip" name="skip" data-autosubmit><?php for ($i = 0; $i < $cap; $i++) : ?><option value="<?= $i ?>"<?= sel($skip, $i) ?>><?= $i === 0 ? e(t('gate.b_skip_none')) : e(t('gate.b_skip_n', ['n' => $i])) ?></option><?php endfor; ?></select><span class="hint"><?= e(t('gate.b_skip_hint')) ?></span></div><?php endif; ?>
    <div class="field"><label class="check" style="margin-top:24px"><input type="hidden" name="back" value="0"><input type="checkbox" name="back" value="1"<?= chk($back) ?> data-autosubmit> <?= e(t('gate.b_back')) ?></label></div>
  </div>
  <details>
    <summary class="btn sm" style="display:inline-flex"><?= icon('users') ?> <?= e(t('gate.b_who')) ?> · <span id="b-count"><?= count($rows) ?></span>/<?= count($all) ?></summary>
    <div class="row" style="margin:10px 0"><button type="button" class="btn sm" data-sel="all"><?= e(t('gate.b_all')) ?></button><button type="button" class="btn sm" data-sel="none"><?= e(t('gate.b_none')) ?></button><button type="submit" class="btn sm primary"><?= e(t('gate.b_update')) ?></button></div>
    <input type="hidden" name="sel[]" value="0">
    <div class="badge-pick">
      <?php foreach ($all as $r) : $on = $picked === null || in_array((int) $r['id'], $picked, true); ?>
        <label class="check"><input type="checkbox" name="sel[]" value="<?= (int) $r['id'] ?>"<?= chk($on) ?>> <span><?= e(person_name($r)) ?> <small class="muted num">#<?= e($r['code']) ?></small> <?= $r['badge_printed_at'] ? '<small class="muted">' . e(t('gate.b_printed_on', ['date' => fmt_date(substr($r['badge_printed_at'], 0, 10))])) . '</small>' : badge('warn', t('gate.b_new')) ?></span></label>
      <?php endforeach; ?>
    </div>
  </details>
  <p class="muted" style="margin:0"><small><?= icon('info') ?> <?= e(t('gate.b_tip')) ?></small></p>
</form>

<?php if ($rows && $layout === 'sheet') : ?>
<div class="card card-pad stack no-print" style="margin-bottom:14px">
  <div class="row" style="justify-content:space-between"><b><?= e(t('gate.b_fill', ['n' => count($rows), 's' => $sheets, 'c' => $cap])) ?></b><span class="muted"><?= $free > 0 ? e(t('gate.b_free', ['n' => $free])) : e(t('gate.b_full')) ?></span></div>
  <div class="progress" aria-hidden="true"><i style="width:<?= (int) round((($sheets * $cap - $free) / max(1, $sheets * $cap)) * 100) ?>%"></i></div>
  <?php if ($free > 0 && $fillCount > 0) : ?><div class="row"><span class="muted"><?= e(t('gate.b_fill_hint', ['n' => $fillCount])) ?></span><a class="btn sm primary" href="<?= e($fillUrl) ?>"><?= icon('plus') ?> <?= e(t('gate.b_fill_btn', ['n' => $fillCount])) ?></a></div>
  <?php elseif ($free > 0) : ?><span class="muted"><small><?= icon('info') ?> <?= e(t('gate.b_free_hint')) ?></small></span><?php endif; ?>
</div>
<?php endif; ?>
<?php if ($rows) : ?>
<form method="post" action="<?= e(url('employees/badges/printed')) ?>" class="card card-pad row no-print" id="printed-bar" style="margin-bottom:14px" hidden>
  <?= csrf_field() ?><?php foreach ($rows as $r) : ?><input type="hidden" name="sel[]" value="<?= (int) $r['id'] ?>"><?php endforeach; ?>
  <span style="flex:1"><?= e(t('gate.b_after_print')) ?></span><button class="btn primary" type="submit"><?= icon('check') ?> <?= e(t('gate.b_mark')) ?></button>
</form>
<?php endif; ?>
<?php if (!$rows) : ?><div class="card card-pad empty"><?= e(t('common.nothing')) ?></div><?php endif; ?>
<div class="badge-scroll">
  <div class="bpages <?= e($layout) ?> fmt-<?= e($fmt) ?>" style="--bc1:<?= e($color) ?>;--cols:<?= (int) $cols ?>;--w:<?= e($size[0]) ?>;--h:<?= e($size[1]) ?>">
    <?php foreach ($pages as $p) : ?>
      <section class="bpage <?= e($p['kind']) ?>">
        <?php foreach ($p['items'] as $it) : ?>
          <?php if ($it === null) : ?><div class="bc-empty"></div><?php else : ?><?= $p['kind'] === 'front' ? $front($it) : $backSide() ?><?php endif; ?>
        <?php endforeach; ?>
      </section>
    <?php endforeach; ?>
  </div>
</div>
<script src="<?= e(asset('vendor/qrcode.js')) ?>"></script>
<script src="<?= e(asset('js/badges.js')) ?>"></script>
