<?php /** @var array $rows @var string $from @var string $to @var int $emp @var string $src @var array $employees @var array $devices @var array $unmatched */ ?>
<div class="page-head">
  <div class="grow"><h1><?= e(t('nav.punches')) ?></h1><p><?= e(t('punches.intro')) ?></p></div>
  <?php $svPage = 'punches'; require ROOT . '/views/partials/saved_views.php'; ?>
  <button type="button" class="btn primary" data-dialog="dlg-add"><?= icon('plus') ?> <?= e(t('punches.add')) ?></button>
</div>

<?php if ($unmatched) : ?>
<div class="flash err" style="background:var(--warn-soft);color:var(--warn);border-color:transparent"><?= icon('alert') ?><span><?= e(t('punches.unmatched_hint')) ?>
  <?php foreach ($unmatched as $u) : ?><a href="<?= e(url('employees/edit?code=' . rawurlencode((string) $u['device_user_id']))) ?>" class="badge warn num" style="margin-inline-end:4px">#<?= e($u['device_user_id']) ?> ×<?= (int) $u['n'] ?></a><?php endforeach; ?></span></div>
<?php endif; ?>

<?php $pq = 'punches?from=' . $from . '&to=' . $to . ($emp ? '&emp=' . $emp : '');
$chips = ['' => t('common.all'), 'web' => t('punches.source_web'), 'manual' => t('punches.source_manual'), 'unmatched' => t('punches.unmatched')];
foreach ($devices as $d) { $chips[(string) $d['id']] = (string) $d['name']; } ?>
<div class="tabs">
  <?php foreach ($chips as $k => $label) : ?><a href="<?= e(url($pq . ($k !== '' ? '&src=' . $k : ''))) ?>" class="<?= $src === (string) $k ? 'on' : '' ?><?= ($counts[(string) $k] ?? 0) === 0 && $k !== '' ? ' zero' : '' ?>"><?= e($label) ?><b class="tab-n"><?= (int) ($counts[(string) $k] ?? 0) ?></b></a><?php endforeach; ?>
</div>

<form class="filters" method="get" action="<?= e(url('punches')) ?>"><input type="hidden" name="src" value="<?= e($src) ?>">
  <div class="field"><label for="f"><?= e(t('leaves.from')) ?></label><input class="input" id="f" type="date" name="from" value="<?= e($from) ?>"></div>
  <div class="field"><label for="t"><?= e(t('leaves.to')) ?></label><input class="input" id="t" type="date" name="to" value="<?= e($to) ?>"></div>
  <div class="field"><label for="emp"><?= e(t('employees.name')) ?></label>
    <select class="input" id="emp" name="emp"><option value="0"><?= e(t('common.all')) ?></option><?php foreach ($employees as $e) : ?><option value="<?= (int) $e['id'] ?>"<?= sel($emp, $e['id']) ?>><?= e(person_name($e)) ?> (#<?= e($e['code']) ?>)</option><?php endforeach; ?></select></div>
  <button class="btn" type="submit"><?= icon('search') ?> <?= e(t('common.search')) ?></button>
</form>

<div class="card"><div class="table-wrap">
<?php if (!$rows) : ?><div class="empty"><?= e(t('punches.none')) ?></div><?php else : ?>
<table class="table">
  <thead><tr><th><?= e(t('punches.when')) ?></th><th><?= e(t('employees.name')) ?></th><th><?= e(t('punches.method')) ?></th><th><?= e(t('punches.source')) ?></th><th><?= e(t('punches.details')) ?></th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r) :
      $meta = $r['meta'] ? (json_decode($r['meta'], true) ?: []) : []; ?>
    <tr>
      <td class="nowrap"><b class="num"><?= e(fmt_time($r['punched_at'])) ?></b> <small class="muted num"><?= e(fmt_date($r['punched_at'])) ?></small></td>
      <td><?php if ($r['first_name'] !== null) : ?><a href="<?= e(url('employees/view?id=' . (int) $r['employee_id'])) ?>"><?= e(person_name($r)) ?></a> <small class="muted num">#<?= e($r['code']) ?></small><?php else : ?><span class="badge warn num">#<?= e($r['device_user_id']) ?></span> <small class="muted"><?= e(t('punches.unknown')) ?></small><?php endif; ?></td>
      <td><?= badge('', t('method.' . $r['method'])) ?></td>
      <td><?= e(punch_source($r)) ?></td>
      <td><small class="muted">
        <?php if (!empty($meta['reason'])) : ?><?= e($meta['reason']) ?><?php endif; ?>
        <?php if (!empty($meta['ip'])) : ?><span class="num"><?= e($meta['ip']) ?></span><?php endif; ?>
        <?php if (!empty($meta['gps'])) : ?>· <?= e(t('punches.gps', ['m' => (int) $meta['gps']['m']])) ?><?php endif; ?>
        <?php if (!empty($meta['selfie'])) : ?>· <a href="<?= e(url('selfie?id=' . (int) $r['id'])) ?>" target="_blank" rel="noopener"><?= e(t('punches.selfie')) ?></a><?php endif; ?>
      </small></td>
      <td class="actions"><?php if (\App\Core\Auth::is('admin')) : ?>
        <form method="post" action="<?= e(url('punches/delete')) ?>" style="display:inline" data-confirm="<?= e(t('punches.confirm_delete')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn sm danger" type="submit" aria-label="<?= e(t('common.delete')) ?>"><?= icon('trash') ?></button></form>
      <?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php if (count($rows) >= 300) : ?><p class="muted" style="padding:10px 18px;margin:0"><?= e(t('common.limit', ['n' => 300])) ?></p><?php endif; ?>
<?php endif; ?>
</div></div>

<dialog id="dlg-add">
  <form method="post" action="<?= e(url('punches/add')) ?>">
    <?= csrf_field() ?>
    <div class="dlg-head"><h2><?= e(t('punches.add')) ?></h2><button type="button" class="btn icon-only ghost" data-close aria-label="<?= e(t('common.close')) ?>"><?= icon('x') ?></button></div>
    <div class="dlg-body stack">
      <p class="muted" style="margin:0"><?= e(t('punches.add_hint')) ?></p>
      <div class="form-grid">
        <div class="field wide"><label for="a-emp"><?= e(t('employees.name')) ?></label>
          <select class="input" id="a-emp" name="employee_id" required><?php foreach ($employees as $e) : ?><option value="<?= (int) $e['id'] ?>"<?= sel($emp, $e['id']) ?>><?= e(person_name($e)) ?> (#<?= e($e['code']) ?>)</option><?php endforeach; ?></select></div>
        <div class="field"><label for="a-date"><?= e(t('common.date')) ?></label><input class="input" id="a-date" type="date" name="date" required value="<?= e($to) ?>" max="<?= e(date('Y-m-d')) ?>"></div>
        <div class="field"><label for="a-time"><?= e(t('punches.time')) ?></label><input class="input num" id="a-time" type="time" name="time" required></div>
        <div class="field wide"><label for="a-reason"><?= e(t('attendance.reason')) ?> *</label><input class="input" id="a-reason" name="reason" required maxlength="200" placeholder="<?= e(t('punches.reason_ph')) ?>"></div>
      </div>
    </div>
    <div class="dlg-foot"><button type="button" class="btn" data-close><?= e(t('common.cancel')) ?></button><button class="btn primary" type="submit"><?= icon('check') ?> <?= e(t('common.save')) ?></button></div>
  </form>
</dialog>
