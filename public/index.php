<?php
declare(strict_types=1);

// Front controller: every page and every device call goes through here.

if (PHP_SAPI === 'cli-server') {
    $p = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if ($p !== '/' && is_file(__DIR__ . $p)) {
        return false;                       // php -S serves the assets itself
    }
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Config;
use App\Core\I18n;
use App\Core\Router;
use App\Core\Settings;
use App\Core\View;

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self' 'wasm-unsafe-eval'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'; object-src 'none'");
if (is_https()) {
    header('Strict-Transport-Security: max-age=31536000');
}
header('Cache-Control: no-store');                  // pages with names and salaries are not kept by the browser (Back after sign-out shows nothing)
header('Permissions-Policy: camera=(self), geolocation=(self), microphone=(), fullscreen=(self)');

$uri = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$base = base_path();
$path = ($base !== '' && str_starts_with($uri, $base)) ? substr($uri, strlen($base)) : $uri;
$path = '/' . trim($path === '' ? '/' : $path, '/');
if ($path === '/index.php') {
    $path = '/';
}

$router = new Router();
(require ROOT . '/app/routes.php')($router);

try {
    if (!str_starts_with($path, '/iclock')) {           // terminals poll all day: they get no session file
        Auth::start();
    }
    $installed = Config::installed();
    if ($installed) {
        $default = Settings::get('default_lang', 'ar');
    } else {
        $accept = strtolower(substr((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), 0, 2));
        $default = isset(I18n::LANGS[$accept]) ? $accept : 'ar';
    }
    I18n::init(I18n::detect($installed ? Auth::user() : null, $default));

    if (!$installed && !in_array($path, ['/install', '/lang'], true)) {
        redirect('install');
    }
    $router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $path);
} catch (Throwable $e) {
    error_log('[' . date('c') . '] ' . $e::class . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    try {
        if (str_starts_with($path, '/iclock')) {
            header('Content-Type: text/plain');
            echo 'ERROR';
        } else {
            View::render('error', ['code' => 500, 'message' => t('error.500'), 'title' => '500'], 'layout_plain');
        }
    } catch (Throwable $e2) {
        echo 'Server error';
    }
}
