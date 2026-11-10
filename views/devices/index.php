<?php /** @var array $devices @var string $serverAddress @var int $serverPort @var array $newPeople */
$addr = 'http://' . $serverAddress . ($serverPort === 80 ? '' : ':' . $serverPort);
$online = static fn (?string $seen): bool => $seen !== null && strtotime($seen) > time() - 900;
?>
<div class="page-head">
  <div class="grow"><h1><?= e(t('nav.devices')) ?></h1><p><?= e(t('devices.intro')) ?></p></div>
  <button type="button" class="btn primary" data-dialog="dlg-device" data-title="<?= e(t('devices.add')) ?>" data-fill='<?= e(json_encode(['id' => 0, 'name' => '', 'brand' => '', 'protocol' => 'zk', 'ip' => '', 'port' => '', 'location' => '', 'enabled' => '1'])) ?>'><?= icon('plus') ?> <?= e(t('devices.add')) ?></button>
</div>

<div class="card" style="margin-bottom:16px"><div class="table-wrap">
<?php if (!$devices) : ?><div class="empty"><?= e(t('devices.none')) ?></div><?php else : ?>
<table class="table">
  <thead><tr><th><?= e(t('devices.name')) ?></th><th><?= e(t('devices.protocol')) ?></th><th><?= e(t('devices.address')) ?></th><th><?= e(t('devices.status')) ?></th><th><?= e(t('devices.last_sync')) ?></th><th><?= e(t('devices.punches')) ?></th><th></th></tr></thead>
  <tbody>
  <?php foreach ($devices as $d) :
      $fill = ['id' => (int) $d['id'], 'name' => $d['name'], 'brand' => (string) $d['brand'], 'protocol' => $d['protocol'], 'ip' => (string) $d['ip'], 'port' => (string) $d['port'], 'location' => (string) $d['location'], 'enabled' => (string) $d['enabled']]; ?>
    <tr>
      <td><b><?= e($d['name']) ?></b><br><small class="muted"><?= e(trim(($d['brand'] ?? '') . ' ' . ($d['model'] ?? ''))) ?> <?= $d['serial'] ? '· SN ' . e($d['serial']) : '' ?></small></td>
      <td><?= badge($d['protocol'] === 'adms' ? 'primary' : '', t('devices.proto.' . $d['protocol'])) ?></td>
      <td class="num"><?= e((string) $d['ip']) ?><?= $d['port'] ? ':' . (int) $d['port'] : '' ?></td>
      <td><?php if (!(int) $d['approved']) : ?><?= badge('bad', t('devices.waiting')) ?>
          <?php elseif (!(int) $d['enabled']) : ?><?= badge('', t('devices.disabled')) ?>
          <?php elseif ($d['protocol'] === 'adms') : ?><span class="dot <?= $online($d['last_seen']) ? 'ok' : 'warn' ?>"></span> <?= e(t($online($d['last_seen']) ? 'devices.online' : 'devices.offline')) ?>
          <?php else : ?><span class="muted">-</span><?php endif; ?></td>
      <td class="num"><small><?= e($d['last_sync'] ? fmt_dt($d['last_sync']) : ($d['last_seen'] ? fmt_dt($d['last_seen']) : '')) ?></small></td>
      <td class="num"><?= (int) $d['punches_total'] ?></td>
      <td class="actions">
        <?php if (!(int) $d['approved']) : ?>
          <form method="post" action="<?= e(url('devices/approve')) ?>" style="display:inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $d['id'] ?>"><button class="btn sm primary" name="decision" value="approve"><?= icon('check') ?> <?= e(t('devices.approve')) ?></button> <button class="btn sm danger" name="decision" value="reject"><?= e(t('devices.reject')) ?></button></form>
        <?php else : ?>
          <button type="button" class="btn sm" data-dialog="dlg-device" data-title="<?= e(t('devices.edit')) ?>" data-fill='<?= e(json_encode($fill)) ?>'><?= icon('edit') ?></button>
          <?php if (\App\Core\Auth::is('admin')) : ?><form method="post" action="<?= e(url('devices/delete')) ?>" style="display:inline" data-confirm="<?= e(t('devices.confirm_delete')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $d['id'] ?>"><button class="btn sm danger" type="submit" aria-label="<?= e(t('common.delete')) ?>"><?= icon('trash') ?></button></form><?php endif; ?>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
</div></div>

<?php if ($newPeople) : ?>
<section class="card" style="margin-bottom:16px">
  <div class="card-head"><h2><?= e(t('devices.new_people')) ?></h2>
    <form method="post" action="<?= e(url('devices/import-users')) ?>"><?= csrf_field() ?><button class="btn primary sm" type="submit"><?= icon('users') ?> <?= e(t('devices.create_all', ['n' => count($newPeople)])) ?></button></form></div>
  <p class="muted" style="padding:12px 18px 0;margin:0"><?= e(t('devices.new_people_hint')) ?></p>
  <div class="card-pad row"><?php foreach (array_slice($newPeople, 0, 40) as $p) : ?><span class="badge"><span class="num">#<?= e($p['device_user_id']) ?></span> <?= e($p['name'] ?? '') ?></span><?php endforeach; ?></div>
</section>
<?php endif; ?>

<div class="grid cols-2">
  <section class="card card-pad stack">
    <h2><?= icon('device') ?> <?= e(t('devices.how_push')) ?></h2>
    <p class="muted" style="margin:0"><?= e(t('devices.how_push_intro')) ?></p>
    <ol class="steps">
      <li><?= e(t('devices.push_1')) ?></li>
      <li><?= e(t('devices.push_2')) ?></li>
      <li><?= e(t('devices.push_3')) ?></li>
    </ol>
    <div class="grid cols-2" style="gap:10px">
      <div><span class="label-text"><?= e(t('devices.server_address')) ?></span><div class="code-box"><?= e($serverAddress) ?></div></div>
      <div><span class="label-text"><?= e(t('devices.server_port')) ?></span><div class="code-box"><?= (int) $serverPort ?></div></div>
    </div>
    <p class="muted" style="margin:0"><small><?= e(t('devices.push_note', ['url' => $addr . '/iclock/cdata'])) ?></small></p>
  </section>
  <section class="card card-pad stack">
    <h2><?= icon('upload') ?> <?= e(t('devices.import_title')) ?></h2>
    <p class="muted" style="margin:0"><?= e(t('devices.import_intro')) ?></p>
    <form method="post" action="<?= e(url('devices/import-file')) ?>" enctype="multipart/form-data" class="stack">
      <?= csrf_field() ?>
      <div class="field"><label for="file"><?= e(t('devices.import_file')) ?></label><input class="input" id="file" type="file" name="file" accept=".csv,.txt,.dat,.log,.tsv" required><span class="hint"><?= e(t('devices.import_hint')) ?></span></div>
      <div><button class="btn primary" type="submit"><?= icon('upload') ?> <?= e(t('devices.import_go')) ?></button></div>
    </form>
  </section>
</div>

<dialog id="dlg-device">
  <form method="post" action="<?= e(url('devices/save')) ?>">
    <?= csrf_field() ?><input type="hidden" name="id" value="0">
    <div class="dlg-head"><h2 data-dlg-title><?= e(t('devices.add')) ?></h2><button type="button" class="btn icon-only ghost" data-close aria-label="<?= e(t('common.close')) ?>"><?= icon('x') ?></button></div>
    <div class="dlg-body stack">
      <div class="form-grid">
        <div class="field wide"><label for="d-name"><?= e(t('devices.name')) ?></label><input class="input" id="d-name" name="name" required maxlength="100"></div>
        <div class="field"><label for="d-brand"><?= e(t('devices.brand')) ?></label><input class="input" id="d-brand" name="brand" maxlength="40" placeholder="ZKTeco, Hikvision..."></div>
        <div class="field"><label for="d-proto"><?= e(t('devices.protocol')) ?></label><select class="input" id="d-proto" name="protocol"><?php foreach (['adms', 'zk', 'csv', 'other'] as $p) : ?><option value="<?= e($p) ?>"><?= e(t('devices.proto.' . $p)) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="d-ip"><?= e(t('devices.ip')) ?></label><input class="input num" id="d-ip" name="ip" dir="ltr" maxlength="45"></div>
        <div class="field"><label for="d-port"><?= e(t('devices.port')) ?></label><input class="input num" id="d-port" name="port" type="number" min="1" max="65535" dir="ltr"></div>
        <div class="field wide"><label for="d-loc"><?= e(t('devices.location')) ?></label><input class="input" id="d-loc" name="location" maxlength="120"></div>
        <div class="field"><label for="d-en"><?= e(t('employees.status')) ?></label><select class="input" id="d-en" name="enabled"><option value="1"><?= e(t('employees.active')) ?></option><option value="0"><?= e(t('devices.disabled')) ?></option></select></div>
      </div>
      <p class="muted" style="margin:0"><small><?= e(t('devices.zk_note')) ?></small></p>
    </div>
    <div class="dlg-foot"><button type="button" class="btn" data-close><?= e(t('common.cancel')) ?></button><button class="btn primary" type="submit"><?= icon('check') ?> <?= e(t('common.save')) ?></button></div>
  </form>
</dialog>
