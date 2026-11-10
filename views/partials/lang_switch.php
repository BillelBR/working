<?php
use App\Core\I18n;

$backPath = '/' . ltrim(substr(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', strlen(base_path())), '/');
?>
<span class="lang-switch">
  <?php foreach (I18n::LANGS as $code => $name) : ?>
    <a href="<?= e(url('lang?l=' . $code . '&back=' . rawurlencode($backPath))) ?>" class="<?= I18n::lang() === $code ? 'on' : '' ?>" lang="<?= e($code) ?>" data-short="<?= e(strtoupper($code)) ?>"><?= e($name) ?></a>
  <?php endforeach; ?>
</span>
