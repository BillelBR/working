<?php /** @var array $rows @var string $f */
$tabs = ['' => 'common.all', 'ok' => 'gate.r_ok', 'unknown' => 'gate.r_unknown', 'duplicate' => 'gate.r_duplicate', 'blocked' => 'gate.r_blocked', 'notlive' => 'gate.r_notlive'];
?>
<div class="page-head">
  <div class="grow"><h1><?= e(t('gate.log_title')) ?></h1><p><?= e(t('gate.log_intro')) ?></p></div>
  <?php $svPage = 'gatelog'; require ROOT . '/views/partials/saved_views.php'; ?>
  <a class="btn primary" href="<?= e(url('gate')) ?>" target="_blank" rel="noopener"><?= icon('door') ?> <?= e(t('nav.gate')) ?></a>
</div>
<div class="tabs">
  <?php foreach ($tabs as $k => $label) : ?><a href="<?= e(url('gate/log' . ($k !== '' ? '?r=' . $k : ''))) ?>" class="<?= $f === $k ? 'on' : '' ?><?= ($counts[$k] ?? 0) === 0 && $k !== '' ? ' zero' : '' ?>"><?= e(t($label)) ?><b class="tab-n"><?= (int) ($counts[$k] ?? 0) ?></b></a><?php endforeach; ?>
</div>
<div class="card"><div class="table-wrap">
<?php if (!$rows) : ?><div class="empty"><?= e(t('gate.log_none')) ?></div><?php else : ?>
<table class="table">
  <thead><tr><th><?= e(t('punches.when')) ?></th><th><?= e(t('employees.name')) ?></th><th><?= e(t('punches.method')) ?></th><th><?= e(t('gate.log_result')) ?></th><th><?= e(t('gate.log_score')) ?></th><th><?= e(t('gate.log_photo')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r) : ?>
    <tr>
      <td class="num nowrap"><?= e(fmt_dt($r['at'])) ?></td>
      <td><?= $r['first_name'] !== null ? e(trim($r['first_name'] . ' ' . $r['last_name'])) : '<span class="muted">-</span>' ?></td>
      <td><?= e(t('gate.s_' . $r['method'])) ?></td>
      <td><?= badge($r['result'] === 'ok' ? 'ok' : (in_array($r['result'], ['unknown', 'suspended', 'left', 'notlive'], true) ? 'bad' : 'warn'), t('gate.r_' . $r['result'])) ?></td>
      <td class="num"><?= $r['score'] !== null ? e((string) $r['score']) : '' ?></td>
      <td><?php if ($r['photo']) : ?><a href="<?= e(url('gate/photo?id=' . (int) $r['id'])) ?>" target="_blank" rel="noopener"><?= icon('camera') ?></a><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
</div></div>
