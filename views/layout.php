<?php
/** @var string $content @var string $title @var string $active */
use App\Core\Auth;
use App\Core\I18n;
use App\Core\Settings;

$active = $active ?? '';
$me = Auth::user();
$isAdmin = $me && $me['role'] === 'admin';
$nav = [
    ['dashboard', '', 'dashboard', 'nav.dashboard'],
    ['attendance', 'attendance', 'calendar-check', 'nav.attendance'],
    ['punches', 'punches', 'list', 'nav.punches'],
    ['employees', 'employees', 'users', 'nav.employees'],
    ['shifts', 'shifts', 'layers', 'nav.shifts'],
    ['leaves', 'leaves', 'sun', 'nav.leaves'],
    ['holidays', 'holidays', 'flag', 'nav.holidays'],
    ['payroll', 'payroll', 'wallet', 'nav.payroll'],
    ['reports', 'reports', 'chart', 'nav.reports'],
];
$tools = [
    ['devices', 'devices', 'device', 'nav.devices'],
    ['kiosk', 'kiosk', 'qr', 'nav.kiosk'],
    ['gate', 'gate', 'door', 'nav.gate'],
    ['gatelog', 'gate/log', 'camera', 'nav.gatelog'],
];
$admin = [
    ['settings', 'settings', 'settings', 'nav.settings'],
    ['users', 'users', 'shield', 'nav.users'],
    ['audit', 'audit', 'log', 'nav.audit'],
];
$back = $_SERVER['REQUEST_URI'] ?? '/';
$backPath = '/' . ltrim(substr(parse_url($back, PHP_URL_PATH) ?: '/', strlen(base_path())), '/') . (isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '' ? '?' . $_SERVER['QUERY_STRING'] : '');
$pendingLeaves = \App\Services\LeaveService::pendingCount();
$unreadNotif = $me ? \App\Services\NotificationService::unread((int) $me['id']) : 0;
$renderNav = static function (array $items) use ($active, $pendingLeaves): void {
    foreach ($items as [$key, $path, $icon, $label]) {
        $count = ($key === 'leaves' && $pendingLeaves > 0) ? '<span class="count" title="' . e(t('leaves.pending_title', ['n' => $pendingLeaves])) . '">' . $pendingLeaves . '</span>' : '';
        echo '<a href="' . e(url($path)) . '" title="' . e(t($label)) . '" class="' . ($active === $key ? 'active' : '') . '"' . ($active === $key ? ' aria-current="page"' : '') . '>' . icon($icon) . '<span>' . e(t($label)) . '</span>' . $count . '</a>';
    }
};
?><!doctype html>
<html lang="<?= e(I18n::lang()) ?>" dir="<?= e(I18n::dir()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="light dark">
<meta name="theme-color" content="#5b45f0">
<meta name="csrf" content="<?= e(\App\Core\Csrf::token()) ?>">
<meta name="export-url" content="<?= e(url('export')) ?>">
<title><?= e($title) ?> · <?= e(Settings::get('company_name')) ?></title>
<link rel="icon" type="image/svg+xml" href="<?= e(asset('favicon.svg')) ?>">
<script src="<?= e(asset('js/theme.js')) ?>"></script>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/pro.css')) ?>">
</head>
<body>
<?php require ROOT . '/views/partials/icons.php'; ?>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <a class="brand" href="<?= e(url('')) ?>"><span class="brand-mark"><?= icon('clock') ?></span><span><?= e(t('app.name')) ?><small class="muted"><?= e(Settings::get('company_name')) ?></small></span></a>
    <nav class="nav" aria-label="<?= e(t('nav.main')) ?>">
      <?php $renderNav($nav); ?>
      <div class="nav-group"><?= e(t('nav.tools')) ?></div>
      <?php $renderNav($tools); ?>
      <?php if ($isAdmin) : ?>
        <div class="nav-group"><?= e(t('nav.admin')) ?></div>
        <?php $renderNav($admin); ?>
      <?php endif; ?>
    </nav>
    <div class="sheet-lang" aria-label="<?= e(t('nav.language')) ?>">
      <?php foreach (I18n::LANGS as $code => $name) : ?>
        <a href="<?= e(url('lang?l=' . $code . '&back=' . rawurlencode($backPath))) ?>" class="<?= I18n::lang() === $code ? 'on' : '' ?>" lang="<?= e($code) ?>"><?= e($name) ?></a>
      <?php endforeach; ?>
    </div>
  </aside>
  <div class="main">
    <header class="topbar">
      <a class="topbar-brand" href="<?= e(url('')) ?>"><span class="brand-mark"><?= icon('clock') ?></span><b><?= e(Settings::get('company_name')) ?></b></a>
      <button type="button" class="btn icon-only ghost collapse-btn" data-nav-collapse title="<?= e(t('nav.menu')) ?>" aria-label="<?= e(t('nav.menu')) ?>"><?= icon('menu') ?></button>
      <span class="spacer"></span>
      <span class="lang-switch" aria-label="<?= e(t('nav.language')) ?>">
        <?php foreach (I18n::LANGS as $code => $name) : ?>
          <a href="<?= e(url('lang?l=' . $code . '&back=' . rawurlencode($backPath))) ?>" class="<?= I18n::lang() === $code ? 'on' : '' ?>" lang="<?= e($code) ?>" data-short="<?= e(strtoupper($code)) ?>"><?= e($name) ?></a>
        <?php endforeach; ?>
      </span>
      <a class="btn icon-only ghost bell" href="<?= e(url('notifications')) ?>" data-notify data-poll="<?= e(url('notifications/poll')) ?>" title="<?= e(t('notif.title')) ?>" aria-label="<?= e(t('notif.title')) ?>"><?= icon('bell') ?><i class="count" data-notify-n<?= $unreadNotif > 0 ? '' : ' hidden' ?>><?= $unreadNotif > 99 ? '99+' : $unreadNotif ?></i></a>
      <button type="button" class="btn icon-only ghost" data-theme-toggle title="<?= e(t('nav.theme')) ?>" aria-label="<?= e(t('nav.theme')) ?>"><?= icon('moon') ?></button>
      <a class="btn ghost" href="<?= e(url('account')) ?>" title="<?= e(t('nav.account')) ?>"><?= icon('user') ?><span><?= e($me['full_name'] ?? '') ?></span></a>
      <form method="post" action="<?= e(url('logout')) ?>"><?= csrf_field() ?><button class="btn icon-only ghost" title="<?= e(t('auth.logout')) ?>" aria-label="<?= e(t('auth.logout')) ?>"><?= icon('logout') ?></button></form>
    </header>
    <main class="content">
      <?php foreach (flashes() as [$type, $msg]) : ?>
        <div class="flash <?= $type === 'ok' ? 'ok' : 'err' ?>" role="<?= $type === 'ok' ? 'status' : 'alert' ?>"><?= icon($type === 'ok' ? 'check' : 'alert') ?><span><?= e($msg) ?></span></div>
      <?php endforeach; ?>
      <?= $content ?>
    </main>
  </div>
</div>
<nav class="bottom-nav" aria-label="<?= e(t('nav.main')) ?>">
  <?php foreach ($nav as [$key, $path, $ic, $label]) : if (!in_array($key, ['dashboard', 'attendance', 'employees', 'leaves'], true)) { continue; } ?>
    <a href="<?= e(url($path)) ?>" class="<?= $active === $key ? 'active' : '' ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><span><?= e(t($label)) ?></span><?= ($key === 'leaves' && $pendingLeaves > 0) ? '<i class="count">' . $pendingLeaves . '</i>' : '' ?></a>
  <?php endforeach; ?>
  <button type="button" data-menu-toggle aria-label="<?= e(t('nav.menu')) ?>"><?= icon('menu') ?><span><?= e(t('nav.more')) ?></span></button>
</nav>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
<script src="<?= e(asset('js/calendar.js')) ?>" defer></script>
<script src="<?= e(asset('js/tables.js')) ?>" defer></script>
<script src="<?= e(asset('js/extras.js')) ?>" defer></script>
</body>
</html>
