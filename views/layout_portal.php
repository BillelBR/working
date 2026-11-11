<?php
/** @var string $content @var string $title @var string $active @var array $me */
use App\Core\I18n;
use App\Core\Settings;

$tabs = [
    ['home', 'me', 'dashboard'], ['attendance', 'me/attendance', 'calendar-check'], ['leaves', 'me/leaves', 'sun'],
    ['payments', 'me/payments', 'wallet'], ['pin', 'me/pin', 'key'],
];
$backPath = '/' . ltrim(substr(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', strlen(base_path())), '/') . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : '');
?><!doctype html>
<html lang="<?= e(I18n::lang()) ?>" dir="<?= e(I18n::dir()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#5b45f0">
<meta name="color-scheme" content="light dark">
<meta name="robots" content="noindex">
<title><?= e($title) ?> · <?= e(Settings::get('company_name')) ?></title>
<link rel="icon" type="image/svg+xml" href="<?= e(asset('favicon.svg')) ?>">
<script src="<?= e(asset('js/theme.js')) ?>"></script>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/pro.css')) ?>">
</head>
<body class="portal">
<?php require ROOT . '/views/partials/icons.php'; ?>
<header class="portal-top">
  <div class="portal-bar">
    <span class="brand"><span class="brand-mark"><?= icon('clock') ?></span><span><?= e(Settings::get('company_name')) ?><small class="muted"><?= e(t('portal.title')) ?></small></span></span>
    <span class="spacer"></span>
    <span class="lang-switch">
      <?php foreach (I18n::LANGS as $code => $name) : ?>
        <a href="<?= e(url('lang?l=' . $code . '&back=' . rawurlencode($backPath))) ?>" class="<?= I18n::lang() === $code ? 'on' : '' ?>" lang="<?= e($code) ?>" data-short="<?= e(strtoupper($code)) ?>"><?= e($name) ?></a>
      <?php endforeach; ?>
    </span>
    <button type="button" class="btn icon-only ghost" data-theme-toggle title="<?= e(t('nav.theme')) ?>" aria-label="<?= e(t('nav.theme')) ?>"><?= icon('moon') ?></button>
    <form method="post" action="<?= e(url('me/logout')) ?>"><?= csrf_field() ?><button class="btn icon-only ghost" title="<?= e(t('auth.logout')) ?>" aria-label="<?= e(t('auth.logout')) ?>"><?= icon('logout') ?></button></form>
  </div>
  <nav class="portal-tabs" aria-label="<?= e(t('nav.main')) ?>">
    <?php foreach ($tabs as [$key, $path, $ic]) : ?>
      <a href="<?= e(url($path)) ?>" class="<?= $active === $key ? 'on' : '' ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><span><?= e(t('portal.' . $key)) ?></span></a>
    <?php endforeach; ?>
  </nav>
</header>
<main class="portal-main">
  <?php foreach (flashes() as [$type, $msg]) : ?>
    <div class="flash <?= $type === 'ok' ? 'ok' : 'err' ?>" role="<?= $type === 'ok' ? 'status' : 'alert' ?>"><?= icon($type === 'ok' ? 'check' : 'alert') ?><span><?= e($msg) ?></span></div>
  <?php endforeach; ?>
  <?= $content ?>
</main>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
<script src="<?= e(asset('js/calendar.js')) ?>" defer></script>
<script src="<?= e(asset('js/tables.js')) ?>" defer></script>
</body>
</html>
