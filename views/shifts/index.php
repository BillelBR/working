<?php /** @var array $shifts @var array $employees @var array $overrides */
$dayOrder = [0, 1, 2, 3, 4, 5, 6];
$daysLabel = static function (string $csv): string {
    $names = [];
    foreach (array_filter(explode(',', $csv), 'strlen') as $d) {
        $names[] = mb_substr(weekday_name((int) $d), 0, 3);
    }
    return implode(' · ', $names);
};
?>
<div class="page-head">
  <div class="grow"><h1><?= e(t('nav.shifts')) ?></h1><p><?= e(t('shifts.intro')) ?></p></div>
  <button type="button" class="btn" data-dialog="dlg-schedule"><?= icon('calendar') ?> <?= e(t('shifts.exception')) ?></button>
  <button type="button" class="btn primary" data-dialog="dlg-shift" data-title="<?= e(t('shifts.new')) ?>" data-fill='<?= e(json_encode(['id' => 0, 'name' => '', 'start_time' => '08:00', 'end_time' => '16:00', 'break_minutes' => 60, 'grace_late' => 10, 'grace_early' => 0, 'overtime_min' => 30, 'overtime_enabled' => true, 'workdays' => [0, 1, 2, 3, 4], 'color' => '#4f46e5', 'active' => '1'])) ?>'><?= icon('plus') ?> <?= e(t('shifts.new')) ?></button>
</div>

<div class="card"><div class="table-wrap">
<?php if (!$shifts) : ?><div class="empty"><?= e(t('shifts.none')) ?></div><?php else : ?>
<table class="table">
  <thead><tr><th><?= e(t('shifts.name')) ?></th><th><?= e(t('shifts.hours')) ?></th><th><?= e(t('shifts.workdays')) ?></th><th><?= e(t('shifts.break')) ?></th><th><?= e(t('shifts.grace')) ?></th><th><?= e(t('shifts.employees')) ?></th><th></th></tr></thead>
  <tbody>
  <?php foreach ($shifts as $s) :
      $fill = ['id' => (int) $s['id'], 'name' => $s['name'], 'start_time' => substr($s['start_time'], 0, 5), 'end_time' => substr($s['end_time'], 0, 5), 'break_minutes' => (int) $s['break_minutes'],
          'grace_late' => (int) $s['grace_late'], 'grace_early' => (int) $s['grace_early'], 'overtime_min' => (int) $s['overtime_min'], 'overtime_enabled' => (bool) $s['overtime_enabled'],
          'workdays' => array_map('intval', array_filter(explode(',', $s['workdays']), 'strlen')), 'color' => $s['color'], 'active' => (string) $s['active']]; ?>
    <tr>
      <td><span class="dot" style="background:<?= e($s['color']) ?>"></span> <b><?= e($s['name']) ?></b> <?= $s['active'] ? '' : badge('', t('shifts.inactive')) ?></td>
      <td class="num nowrap"><?= e(substr($s['start_time'], 0, 5)) ?> → <?= e(substr($s['end_time'], 0, 5)) ?> <?= $s['end_time'] <= $s['start_time'] ? badge('info', t('shifts.overnight')) : '' ?></td>
      <td><small><?= e($daysLabel($s['workdays'])) ?></small></td>
      <td class="num"><?= (int) $s['break_minutes'] ?> min</td>
      <td class="num"><?= (int) $s['grace_late'] ?> / <?= (int) $s['grace_early'] ?> min</td>
      <td class="num"><?= (int) $s['n'] ?></td>
      <td class="actions">
        <button type="button" class="btn sm" data-dialog="dlg-shift" data-title="<?= e(t('shifts.edit')) ?>" data-fill='<?= e(json_encode($fill)) ?>'><?= icon('edit') ?> <?= e(t('common.edit')) ?></button>
        <?php if ((int) $s['n'] === 0) : ?>
        <form method="post" action="<?= e(url('shifts/delete')) ?>" style="display:inline" data-confirm="<?= e(t('common.confirm_delete')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $s['id'] ?>"><button class="btn sm danger" type="submit" aria-label="<?= e(t('common.delete')) ?>"><?= icon('trash') ?></button></form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
</div></div>

<section class="card" style="margin-top:16px">
  <div class="card-head"><h2><?= e(t('shifts.exceptions')) ?></h2></div>
  <p class="muted" style="padding:12px 18px 0;margin:0"><?= e(t('shifts.exceptions_hint')) ?></p>
  <div class="table-wrap">
  <?php if (!$overrides) : ?><div class="empty"><?= e(t('common.nothing')) ?></div><?php else : ?>
  <table class="table"><thead><tr><th><?= e(t('common.date')) ?></th><th><?= e(t('employees.name')) ?></th><th><?= e(t('employees.shift')) ?></th><th></th></tr></thead><tbody>
  <?php foreach ($overrides as $o) : ?>
    <tr><td class="num"><?= e(fmt_date($o['work_date'])) ?></td><td><?= e(person_name($o)) ?> <small class="muted">#<?= e($o['code']) ?></small></td>
      <td><?= $o['shift_id'] === null ? badge('info', t('shifts.day_off')) : e($o['shift_name']) ?></td>
      <td class="actions"><form method="post" action="<?= e(url('shifts/schedule')) ?>" style="display:inline"><?= csrf_field() ?><input type="hidden" name="mode" value="clear"><input type="hidden" name="employee_id" value="<?= (int) $o['employee_id'] ?>"><input type="hidden" name="from" value="<?= e($o['work_date']) ?>"><button class="btn sm danger" type="submit" aria-label="<?= e(t('common.delete')) ?>"><?= icon('trash') ?></button></form></td></tr>
  <?php endforeach; ?>
  </tbody></table>
  <?php endif; ?>
  </div>
</section>

<dialog id="dlg-shift">
  <form method="post" action="<?= e(url('shifts/save')) ?>">
    <?= csrf_field() ?><input type="hidden" name="id" value="0">
    <div class="dlg-head"><h2 data-dlg-title><?= e(t('shifts.new')) ?></h2><button type="button" class="btn icon-only ghost" data-close aria-label="<?= e(t('common.close')) ?>"><?= icon('x') ?></button></div>
    <div class="dlg-body stack">
      <div class="form-grid">
        <div class="field wide"><label for="s-name"><?= e(t('shifts.name')) ?></label><input class="input" id="s-name" name="name" required maxlength="80"></div>
        <div class="field"><label for="s-start"><?= e(t('shifts.start')) ?></label><input class="input num" id="s-start" name="start_time" type="time" required></div>
        <div class="field"><label for="s-end"><?= e(t('shifts.end')) ?></label><input class="input num" id="s-end" name="end_time" type="time" required><span class="hint"><?= e(t('shifts.end_hint')) ?></span></div>
        <div class="field"><label for="s-break"><?= e(t('shifts.break')) ?> (min)</label><input class="input num" id="s-break" name="break_minutes" type="number" min="0" max="600"></div>
        <div class="field"><label for="s-color"><?= e(t('shifts.color')) ?></label><input class="input" id="s-color" name="color" type="color"></div>
        <div class="field"><label for="s-gl"><?= e(t('shifts.grace_late')) ?> (min)</label><input class="input num" id="s-gl" name="grace_late" type="number" min="0" max="240"><span class="hint"><?= e(t('shifts.grace_late_hint')) ?></span></div>
        <div class="field"><label for="s-ge"><?= e(t('shifts.grace_early')) ?> (min)</label><input class="input num" id="s-ge" name="grace_early" type="number" min="0" max="240"></div>
        <div class="field wide"><span class="label-text"><?= e(t('shifts.workdays')) ?></span>
          <div class="days"><?php foreach ($dayOrder as $d) : ?><label><input type="checkbox" name="workdays[]" value="<?= $d ?>"> <?= e(weekday_name($d)) ?></label><?php endforeach; ?></div></div>
        <div class="field"><label class="check"><input type="checkbox" name="overtime_enabled" value="1"> <?= e(t('shifts.overtime')) ?></label></div>
        <div class="field"><label for="s-ot"><?= e(t('shifts.overtime_min')) ?> (min)</label><input class="input num" id="s-ot" name="overtime_min" type="number" min="0" max="600"></div>
        <div class="field"><label for="s-active"><?= e(t('employees.status')) ?></label><select class="input" id="s-active" name="active"><option value="1"><?= e(t('employees.active')) ?></option><option value="0"><?= e(t('shifts.inactive')) ?></option></select></div>
      </div>
    </div>
    <div class="dlg-foot"><button type="button" class="btn" data-close><?= e(t('common.cancel')) ?></button><button class="btn primary" type="submit"><?= icon('check') ?> <?= e(t('common.save')) ?></button></div>
  </form>
</dialog>

<dialog id="dlg-schedule">
  <form method="post" action="<?= e(url('shifts/schedule')) ?>">
    <?= csrf_field() ?><input type="hidden" name="mode" value="set">
    <div class="dlg-head"><h2><?= e(t('shifts.exception')) ?></h2><button type="button" class="btn icon-only ghost" data-close aria-label="<?= e(t('common.close')) ?>"><?= icon('x') ?></button></div>
    <div class="dlg-body stack">
      <p class="muted" style="margin:0"><?= e(t('shifts.exceptions_hint')) ?></p>
      <div class="form-grid">
        <div class="field wide"><label for="x-emp"><?= e(t('employees.name')) ?></label>
          <select class="input" id="x-emp" name="employee_id" required><?php foreach ($employees as $e) : ?><option value="<?= (int) $e['id'] ?>"><?= e(person_name($e)) ?> (#<?= e($e['code']) ?>)</option><?php endforeach; ?></select></div>
        <div class="field"><label for="x-from"><?= e(t('leaves.from')) ?></label><input class="input" id="x-from" name="from" type="date" required value="<?= e(date('Y-m-d')) ?>"></div>
        <div class="field"><label for="x-to"><?= e(t('leaves.to')) ?></label><input class="input" id="x-to" name="to" type="date" value="<?= e(date('Y-m-d')) ?>"></div>
        <div class="field wide"><label for="x-shift"><?= e(t('employees.shift')) ?></label>
          <select class="input" id="x-shift" name="shift_id"><option value="off"><?= e(t('shifts.day_off')) ?></option><?php foreach ($shifts as $s) : if ($s['active']) : ?><option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?> (<?= e(substr($s['start_time'], 0, 5)) ?>-<?= e(substr($s['end_time'], 0, 5)) ?>)</option><?php endif; endforeach; ?></select></div>
      </div>
    </div>
    <div class="dlg-foot"><button type="button" class="btn" data-close><?= e(t('common.cancel')) ?></button><button class="btn primary" type="submit"><?= icon('check') ?> <?= e(t('common.save')) ?></button></div>
  </form>
</dialog>
