<?php
/** @var string $content @var string $title */
use App\Core\I18n;
use App\Core\Settings;

?><!doctype html>
<html lang="<?= e(I18n::lang()) ?>" dir="<?= e(I18n::dir()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="light dark">
<meta name="theme-color" content="#5b45f0">
<meta name="robots" content="noindex">
<title><?= e($title) ?> · <?= e(Settings::get('company_name')) ?></title>
<link rel="icon" type="image/svg+xml" href="<?= e(asset('favicon.svg')) ?>">
<script src="<?= e(asset('js/theme.js')) ?>"></script>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="gate-body">
<?php require ROOT . '/views/partials/icons.php'; ?>
<?= $content ?>
</body>
</html>
