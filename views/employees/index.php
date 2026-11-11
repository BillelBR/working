<?php /** @var array $rows @var string $q @var int $dep @var string $status @var array $departments */ ?>
<div class="page-head">
  <div class="grow"><h1><?= e(t('nav.employees')) ?></h1><p><?= e(t('employees.count', ['n' => count($rows)])) ?></p></div>
  <?php $svPage = 'employees'; require ROOT . '/views/partials/saved_views.php'; ?>
  <button type="button" class="btn" data-dialog="dlg-deps"><?= icon('layers') ?> <?= e(t('employees.departments')) ?></button>
  <a class="btn" href="<?= e(url('employees/access')) ?>"><?= icon('send') ?> <?= e(t('access.title')) ?></a>
  <a class="btn" href="<?= e(url('employees/badges')) ?>"><?= icon('qr') ?> <?= e(t('gate.b_open')) ?></a>
  <a class="btn primary" href="<?= e(url('employees/edit')) ?>"><?= icon('plus') ?> <?= e(t('employees.new')) ?></a>
</div>

<div class="tabs">
  <?php foreach (['active' => 'employees.active', 'suspended' => 'employees.suspended', 'inactive' => 'employees.inactive', 'all' => 'common.all'] as $s => $l) : ?><a href="<?= e(url('employees?status=' . $s . ($q !== '' ? '&q=' . rawurlencode($q) : '') . ($dep ? '&dep=' . $dep : ''))) ?>" class="<?= $status === $s ? 'on' : '' ?><?= $counts[$s] === 0 && $s !== 'all' ? ' zero' : '' ?>"><?= e(t($l)) ?><b class="tab-n"><?= (int) $counts[$s] ?></b></a><?php endforeach; ?>
</div>

<form class="filters" method="get" action="<?= e(url('employees')) ?>"><input type="hidden" name="status" value="<?= e($status) ?>">
  <div class="field" style="flex:1;min-width:220px"><label for="q"><?= e(t('common.search')) ?></label><input class="input" id="q" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('employees.search_ph')) ?>"></div>
  <div class="field"><label for="dep"><?= e(t('employees.department')) ?></label>
    <select class="input" id="dep" name="dep" data-autosubmit><option value="0"><?= e(t('common.all')) ?></option><?php foreach ($departments as $d) : ?><option value="<?= (int) $d['id'] ?>"<?= sel($dep, $d['id']) ?>><?= e($d['name']) ?></option><?php endforeach; ?></select></div>
  <button class="btn" type="submit"><?= icon('search') ?> <?= e(t('common.search')) ?></button>
</form>

<div class="card"><div class="table-wrap">
<?php if (!$rows) : ?><div class="empty"><?= e(t('employees.none')) ?></div><?php else : ?>
<table class="table">
  <thead><tr><th><?= e(t('employees.code')) ?></th><th><?= e(t('employees.name')) ?></th><th><?= e(t('employees.department')) ?></th><th><?= e(t('employees.shift')) ?></th><th><?= e(t('employees.today')) ?></th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r) : ?>
    <tr>
      <td class="num"><?= e($r['code']) ?></td>
      <td><a class="person" href="<?= e(url('employees/view?id=' . (int) $r['id'])) ?>"><?= avatar($r) ?><span><b><?= e(person_name($r)) ?></b><small class="muted"><?= e($r['position'] ?? '') ?></small></span></a></td>
      <td><?= e($r['dept'] ?? '') ?></td>
      <td><?php if ($r['shift_name']) : ?><span class="dot" style="background:<?= e($r['shift_color']) ?>"></span> <?= e($r['shift_name']) ?><?php else : ?><span class="badge warn"><?= e(t('employees.no_shift')) ?></span><?php endif; ?></td>
      <td><?php if ($r['status'] === 'inactive') : ?><?= badge('', t('employees.inactive')) ?><?php elseif ($r['status'] === 'suspended') : ?><?= badge('warn', t('employees.suspended')) ?><?php elseif ($r['today'] === 'pending' && $r['first_in']) : ?><?= badge('ok', t('status.present')) ?> <small class="num muted"><?= e(fmt_time($r['first_in'])) ?></small><?php else : ?><?= status_badge($r['today']) ?><?php endif; ?><?php if ((int) $r['late_minutes'] > 0) : ?> <?= badge('warn', t('status.late')) ?><?php endif; ?></td>
      <td class="actions"><a class="btn sm" href="<?= e(url('employees/edit?id=' . (int) $r['id'])) ?>"><?= icon('edit') ?> <?= e(t('common.edit')) ?></a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
</div></div>

<dialog id="dlg-deps">
  <div class="dlg-head"><h2><?= e(t('employees.departments')) ?></h2><button type="button" class="btn icon-only ghost" data-close aria-label="<?= e(t('common.close')) ?>"><?= icon('x') ?></button></div>
  <div class="dlg-body stack">
    <?php foreach ($departments as $d) : ?>
      <form method="post" action="<?= e(url('employees/department')) ?>" class="row" data-confirm="<?= e(t('common.confirm_delete')) ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
        <span style="flex:1"><b><?= e($d['name']) ?></b> <small class="muted">(<?= (int) $d['n'] ?>)</small></span>
        <button class="btn sm danger" type="submit"><?= icon('trash') ?></button>
      </form>
    <?php endforeach; ?>
    <form method="post" action="<?= e(url('employees/department')) ?>" class="row">
      <?= csrf_field() ?><input type="hidden" name="action" value="add">
      <input class="input" name="name" style="flex:1" maxlength="100" placeholder="<?= e(t('employees.new_department')) ?>" required>
      <button class="btn primary" type="submit"><?= icon('plus') ?> <?= e(t('common.add')) ?></button>
    </form>
  </div>
</dialog>
