<?php /** @var string $date @var array $rows @var int $dep @var string $filter @var array $departments @var ?string $holiday */
$prev = date('Y-m-d', strtotime($date . ' -1 day'));
$next = date('Y-m-d', strtotime($date . ' +1 day'));
$isToday = $date === date('Y-m-d');
$filters = ['' => 'common.all', 'present' => 'status.present', 'late' => 'status.late', 'absent' => 'status.absent', 'leave' => 'status.leave', 'incomplete' => 'status.incomplete', 'pending' => 'status.pending'];
$qsf = static fn (string $f): string => 'attendance?date=' . $date . ($dep ? '&dep=' . $dep : '') . ($f !== '' ? '&f=' . $f : '');
?>
<div class="page-head">
  <div class="grow"><h1><?= e(t('nav.attendance')) ?></h1>
    <p><?= e(weekday_name((int) date('w', strtotime($date)))) ?> <span class="num"><?= e(fmt_date($date)) ?></span><?= $holiday ? ' · ' . badge('info', $holiday) : '' ?></p></div>
  <a class="btn icon-only" href="<?= e(url('attendance?date=' . $prev)) ?>" aria-label="<?= e(t('common.previous')) ?>"><?= icon('chev-left', 'flip') ?></a>
  <form method="get" action="<?= e(url('attendance')) ?>" class="row"><input class="input" type="date" name="date" value="<?= e($date) ?>" max="<?= e(date('Y-m-d')) ?>" data-autosubmit aria-label="<?= e(t('common.date')) ?>" style="width:auto"></form>
  <?php if (!$isToday) : ?><a class="btn icon-only" href="<?= e(url('attendance?date=' . $next)) ?>" aria-label="<?= e(t('common.next')) ?>"><?= icon('chev-right', 'flip') ?></a><?php endif; ?>
  <?php $svPage = 'attendance'; require ROOT . '/views/partials/saved_views.php'; ?>
  <button type="button" class="btn" data-dialog="dlg-recalc"><?= icon('clock') ?> <?= e(t('attendance.recalc')) ?></button>
</div>

<div class="tabs">
  <?php foreach ($filters as $f => $label) : ?><a href="<?= e(url($qsf($f))) ?>" class="<?= $filter === $f ? 'on' : '' ?><?= ($counts[$f] ?? 0) === 0 && $f !== '' ? ' zero' : '' ?>"><?= e(t($label)) ?><b class="tab-n"><?= (int) ($counts[$f] ?? 0) ?></b></a><?php endforeach; ?>
  <form method="get" action="<?= e(url('attendance')) ?>" style="margin-inline-start:auto"><input type="hidden" name="date" value="<?= e($date) ?>"><input type="hidden" name="f" value="<?= e($filter) ?>">
    <select class="input" name="dep" data-autosubmit style="width:auto;min-height:34px;padding:4px 10px" aria-label="<?= e(t('employees.department')) ?>"><option value="0"><?= e(t('employees.department')) ?>: <?= e(t('common.all')) ?></option><?php foreach ($departments as $d) : ?><option value="<?= (int) $d['id'] ?>"<?= sel($dep, $d['id']) ?>><?= e($d['name']) ?></option><?php endforeach; ?></select></form>
</div>

<div class="card"><div class="table-wrap">
<?php if (!$rows) : ?><div class="empty"><?= e(t('attendance.none')) ?></div><?php else : ?>
<table class="table">
  <thead><tr><th><?= e(t('employees.name')) ?></th><th><?= e(t('employees.shift')) ?></th><th><?= e(t('attendance.status')) ?></th><th><?= e(t('attendance.in')) ?></th><th><?= e(t('attendance.out')) ?></th><th><?= e(t('attendance.worked')) ?></th><th><?= e(t('attendance.late')) ?></th><th><?= e(t('attendance.early')) ?></th><th><?= e(t('attendance.overtime')) ?></th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r) :
      $fill = ['employee_id' => (int) $r['id'], 'date' => $date, 'status' => in_array($r['status'], ['present', 'absent', 'leave', 'off', 'holiday', 'incomplete'], true) ? $r['status'] : 'present',
          'worked' => (int) $r['worked_minutes'], 'late' => (int) $r['late_minutes'], 'early' => (int) $r['early_minutes'], 'overtime' => (int) $r['overtime_minutes'], 'note' => (string) $r['note']]; ?>
    <tr>
      <td><a class="person" href="<?= e(url('employees/view?id=' . (int) $r['id'])) ?>"><?= avatar($r) ?><span><b><?= e(person_name($r)) ?></b><small class="muted num">#<?= e($r['code']) ?></small></span></a></td>
      <td class="num nowrap"><?= $r['shift_name'] ? e(substr($r['start_time'], 0, 5) . '-' . substr($r['end_time'], 0, 5)) : '<span class="muted">-</span>' ?></td>
      <td><?php if ($r['status'] === 'pending' && $r['first_in']) : ?><?= badge('ok', t('status.present')) ?><?php else : ?><?= status_badge($r['status']) ?><?php endif; ?> <?= $r['manual'] ? badge('primary', t('attendance.manual')) : '' ?> <?= anomaly_badges($r['anomalies']) ?></td>
      <td class="num"><?= e(fmt_time($r['first_in'])) ?></td>
      <td class="num"><?= e(fmt_time($r['last_out'])) ?></td>
      <td class="num"><?= $r['worked_minutes'] > 0 ? e(fmt_min((int) $r['worked_minutes'])) : '' ?></td>
      <td class="num"><?= $r['late_minutes'] > 0 ? '<span class="badge warn">' . e(fmt_min((int) $r['late_minutes'])) . '</span>' : '' ?></td>
      <td class="num"><?= $r['early_minutes'] > 0 ? e(fmt_min((int) $r['early_minutes'])) : '' ?></td>
      <td class="num"><?= $r['overtime_minutes'] > 0 ? '<span class="badge info">' . e(fmt_min((int) $r['overtime_minutes'])) . '</span>' : '' ?></td>
      <td class="actions">
        <a class="btn sm ghost" href="<?= e(url('punches?emp=' . (int) $r['id'] . '&from=' . $date . '&to=' . $date)) ?>" title="<?= e(t('nav.punches')) ?>"><?= icon('list') ?></a>
        <button type="button" class="btn sm" data-dialog="dlg-edit" data-title="<?= e(person_name($r)) ?>" data-fill='<?= e(json_encode($fill)) ?>'><?= icon('edit') ?></button>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
</div></div>

<dialog id="dlg-edit">
  <form method="post" action="<?= e(url('attendance/edit')) ?>">
    <?= csrf_field() ?><input type="hidden" name="employee_id" value=""><input type="hidden" name="date" value="<?= e($date) ?>">
    <div class="dlg-head"><h2 data-dlg-title><?= e(t('attendance.edit')) ?></h2><button type="button" class="btn icon-only ghost" data-close aria-label="<?= e(t('common.close')) ?>"><?= icon('x') ?></button></div>
    <div class="dlg-body stack">
      <p class="muted" style="margin:0"><?= e(t('attendance.edit_hint')) ?></p>
      <div class="form-grid">
        <div class="field wide"><label for="e-status"><?= e(t('attendance.status')) ?></label>
          <select class="input" id="e-status" name="status"><?php foreach (['present', 'absent', 'leave', 'off', 'holiday', 'incomplete'] as $s) : ?><option value="<?= e($s) ?>"><?= e(t('status.' . $s)) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="e-worked"><?= e(t('attendance.worked')) ?> (min)</label><input class="input num" id="e-worked" name="worked" type="number" min="0" max="1440"></div>
        <div class="field"><label for="e-late"><?= e(t('attendance.late')) ?> (min)</label><input class="input num" id="e-late" name="late" type="number" min="0" max="1440"></div>
        <div class="field"><label for="e-early"><?= e(t('attendance.early')) ?> (min)</label><input class="input num" id="e-early" name="early" type="number" min="0" max="1440"></div>
        <div class="field"><label for="e-ot"><?= e(t('attendance.overtime')) ?> (min)</label><input class="input num" id="e-ot" name="overtime" type="number" min="0" max="1440"></div>
        <div class="field wide"><label for="e-note"><?= e(t('attendance.reason')) ?> *</label><input class="input" id="e-note" name="note" required maxlength="255"></div>
      </div>
    </div>
    <div class="dlg-foot"><button type="button" class="btn" data-close><?= e(t('common.cancel')) ?></button><button class="btn primary" type="submit"><?= icon('check') ?> <?= e(t('common.save')) ?></button></div>
  </form>
</dialog>

<dialog id="dlg-recalc">
  <form method="post" action="<?= e(url('attendance/recalc')) ?>">
    <?= csrf_field() ?>
    <div class="dlg-head"><h2><?= e(t('attendance.recalc')) ?></h2><button type="button" class="btn icon-only ghost" data-close aria-label="<?= e(t('common.close')) ?>"><?= icon('x') ?></button></div>
    <div class="dlg-body stack">
      <p class="muted" style="margin:0"><?= e(t('attendance.recalc_hint')) ?></p>
      <div class="form-grid">
        <div class="field"><label for="r-from"><?= e(t('leaves.from')) ?></label><input class="input" id="r-from" name="from" type="date" value="<?= e(date('Y-m-d', strtotime('-30 days'))) ?>"></div>
        <div class="field"><label for="r-to"><?= e(t('leaves.to')) ?></label><input class="input" id="r-to" name="to" type="date" value="<?= e(date('Y-m-d')) ?>"></div>
        <?php if (\App\Core\Auth::is('admin')) : ?><div class="field wide"><label class="check"><input type="checkbox" name="force" value="1"> <?= e(t('attendance.force')) ?></label></div><?php endif; ?>
      </div>
    </div>
    <div class="dlg-foot"><button type="button" class="btn" data-close><?= e(t('common.cancel')) ?></button><button class="btn primary" type="submit"><?= e(t('attendance.recalc')) ?></button></div>
  </form>
</dialog>
