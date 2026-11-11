<?php /** @var array $rows @var array $all @var ?array $picked @var string $fmt @var string $layout @var bool $back @var int $dep @var array $departments @var array $pages @var int $cols @var string $company @var string $logo @var string $color @var string $note */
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
    <div class="field"><label class="check" style="margin-top:24px"><input type="hidden" name="back" value="0"><input type="checkbox" name="back" value="1"<?= chk($back) ?> data-autosubmit> <?= e(t('gate.b_back')) ?></label></div>
  </div>
  <details>
    <summary class="btn sm" style="display:inline-flex"><?= icon('users') ?> <?= e(t('gate.b_who')) ?> · <span id="b-count"><?= count($rows) ?></span>/<?= count($all) ?></summary>
    <div class="row" style="margin:10px 0"><button type="button" class="btn sm" data-sel="all"><?= e(t('gate.b_all')) ?></button><button type="button" class="btn sm" data-sel="none"><?= e(t('gate.b_none')) ?></button><button type="submit" class="btn sm primary"><?= e(t('gate.b_update')) ?></button></div>
    <input type="hidden" name="sel[]" value="0">
    <div class="badge-pick">
      <?php foreach ($all as $r) : $on = $picked === null || in_array((int) $r['id'], $picked, true); ?>
        <label class="check"><input type="checkbox" name="sel[]" value="<?= (int) $r['id'] ?>"<?= chk($on) ?>> <span><?= e(person_name($r)) ?> <small class="muted num">#<?= e($r['code']) ?></small></span></label>
      <?php endforeach; ?>
    </div>
  </details>
  <p class="muted" style="margin:0"><small><?= icon('info') ?> <?= e(t('gate.b_tip')) ?></small></p>
</form>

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
