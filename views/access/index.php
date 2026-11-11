<?php /** @var array $rows @var string $base @var bool $local @var bool $portal */ ?>
<div class="page-head">
  <div class="grow"><h1><?= e(t('access.title')) ?></h1><p><?= e(t('access.intro')) ?></p></div>
  <a class="btn" href="<?= e(url('employees')) ?>"><?= icon('chev-left', 'flip') ?> <?= e(t('common.back')) ?></a>
</div>
<?php if (!$portal) : ?><div class="flash err"><?= icon('alert') ?><span><?= e(t('access.portal_off')) ?></span></div><?php endif; ?>
<?php if ($local) : ?><div class="flash err"><?= icon('alert') ?><span><?= e(t('access.local_warning')) ?> <a href="<?= e(url('settings')) ?>"><?= e(t('nav.settings')) ?></a></span></div><?php endif; ?>
<p class="muted"><?= e(t('access.address')) ?> <b class="num" dir="ltr"><?= e($base) ?>/me/login</b></p>
<div class="card"><div class="table-wrap"><table class="table">
  <thead><tr><th><?= e(t('employees.name')) ?></th><th><?= e(t('employees.phone')) ?></th><th><?= e(t('access.state')) ?></th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r) : ?>
    <tr>
      <td><div class="person"><?= avatar($r) ?><div><b><?= e(person_name($r)) ?></b><small class="muted num">#<?= e($r['code']) ?></small></div></div></td>
      <td class="num" dir="ltr" style="text-align:start"><?= $r['phone'] ? e($r['phone']) : '<span class="muted">-</span>' ?><?= $r['phone'] && !$r['intl'] ? ' ' . badge('warn', t('access.bad_phone')) : '' ?></td>
      <td><?php if (!$r['has_pin']) : ?><?= badge('warn', t('access.none')) ?><?php elseif ($r['pin_temp']) : ?><?= badge('info', t('access.waiting', ['date' => fmt_date(substr($r['pin_temp'], 0, 10))])) ?><?php else : ?><?= badge('ok', t('access.active')) ?><?php endif; ?></td>
      <td class="actions">
        <form method="post" action="<?= e(url('employees/access/send')) ?>"<?= $r['has_pin'] ? ' data-confirm="' . e(t('access.confirm_new')) . '"' : '' ?> style="display:inline">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
          <button class="btn sm<?= $r['has_pin'] ? '' : ' primary' ?>" type="submit"><?= icon('key') ?> <?= e(t($r['has_pin'] ? 'access.resend' : 'access.create')) ?></button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div></div>
