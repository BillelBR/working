<?php /** @var array $rows @var array $balance @var int $year @var array $types @var array $old */
$o = static fn (string $k, string $d = ''): string => e($old[$k] ?? $d);
?>
<div class="page-head"><div class="grow"><h1><?= e(t('portal.leaves')) ?></h1><p><?= e(t('portal.leaves_intro')) ?></p></div></div>

<div class="grid cols-2" style="margin-bottom:16px">
  <section class="card card-pad stack">
    <h2><?= icon('sun') ?> <?= e(t('portal.leave_balance')) ?> <span class="num"><?= (int) $year ?></span></h2>
    <div class="grid" style="grid-template-columns:repeat(3,1fr);gap:8px;text-align:center">
      <div><div class="num" style="font-size:1.6rem;font-weight:700"><?= (int) $balance['allowance'] ?></div><small class="muted"><?= e(t('portal.allowance')) ?></small></div>
      <div><div class="num" style="font-size:1.6rem;font-weight:700"><?= (int) $balance['used'] ?></div><small class="muted"><?= e(t('portal.used')) ?></small></div>
      <div><div class="num" style="font-size:1.6rem;font-weight:700;color:<?= $balance['left'] < 0 ? 'var(--bad)' : 'var(--ok)' ?>"><?= (int) $balance['left'] ?></div><small class="muted"><?= e(t('portal.left')) ?></small></div>
    </div>
    <?php if ($balance['pending'] > 0) : ?><small class="muted"><?= e(t('portal.pending_days', ['n' => $balance['pending']])) ?></small><?php endif; ?>
    <small class="muted"><?= icon('info') ?> <?= e(t('portal.calendar_days')) ?></small>
  </section>

  <section class="card card-pad stack">
    <h2><?= icon('plus') ?> <?= e(t('portal.ask_leave')) ?></h2>
    <form method="post" action="<?= e(url('me/leaves/request')) ?>" class="stack">
      <?= csrf_field() ?>
      <div class="form-grid">
        <div class="field wide"><label for="type"><?= e(t('leaves.type')) ?></label>
          <select class="input" id="type" name="type"><?php foreach ($types as $ty) : ?><option value="<?= e($ty) ?>"<?= sel($old['type'] ?? 'annual', $ty) ?>><?= e(t('leave.type.' . $ty)) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="from"><?= e(t('leaves.from')) ?></label><input class="input" id="from" type="date" name="start_date" required value="<?= $o('start_date', date('Y-m-d')) ?>"></div>
        <div class="field"><label for="to"><?= e(t('leaves.to')) ?></label><input class="input" id="to" type="date" name="end_date" value="<?= $o('end_date', date('Y-m-d')) ?>"></div>
        <div class="field wide"><label for="reason"><?= e(t('leaves.reason')) ?></label><input class="input" id="reason" name="reason" maxlength="255" value="<?= $o('reason') ?>" placeholder="<?= e(t('portal.reason_ph')) ?>"></div>
      </div>
      <button class="btn primary" type="submit"><?= icon('check') ?> <?= e(t('portal.send_request')) ?></button>
    </form>
  </section>
</div>

<section class="card">
  <div class="card-head"><h2><?= e(t('portal.my_requests')) ?></h2></div>
  <?php if (!$rows) : ?><div class="empty"><?= e(t('portal.no_requests')) ?></div><?php else : ?>
  <ul class="req-list">
    <?php foreach ($rows as $l) : ?>
      <li>
        <div class="req-main">
          <div class="req-title"><b><?= e(t('leave.type.' . $l['type'])) ?></b>
            <?= $l['status'] === 'pending' ? badge('warn', t('leaves.st_pending')) : ($l['status'] === 'approved' ? badge('ok', t('leaves.st_approved')) : badge('bad', t('leaves.st_rejected'))) ?></div>
          <div class="num"><?= e(fmt_date($l['start_date'])) ?>  –  <?= e(fmt_date($l["end_date"])) ?> <small class="muted">(<?= (int) \App\Services\LeaveService::days($l['start_date'], $l['end_date']) ?> <?= e(t('leaves.days')) ?>)</small></div>
          <?php if ($l['reason']) : ?><small class="muted"><?= e($l['reason']) ?></small><?php endif; ?>
          <?php if ($l['decision_note']) : ?><small><b><?= e(t('leaves.decision')) ?>:</b> <?= e($l['decision_note']) ?></small><?php endif; ?>
        </div>
        <?php if ($l['status'] === 'pending') : ?>
          <form method="post" action="<?= e(url('me/leaves/cancel')) ?>" data-confirm="<?= e(t('portal.confirm_cancel')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $l['id'] ?>"><button class="btn sm danger" type="submit"><?= e(t('portal.cancel_request')) ?></button></form>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>
