<?php
declare(strict_types=1);

// Loaded by public/index.php and by every script in bin/. Sets up the autoloader, the helpers and the time zone.

define('ROOT', dirname(__DIR__));
define('APP_VERSION', '0.1.0');
define('ASSET_V', APP_VERSION . '.1');

mb_internal_encoding('UTF-8');
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', ROOT . '/storage/logs/php-error.log');

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = ROOT . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

require ROOT . '/app/Core/helpers.php';
require ROOT . '/app/Core/ui.php';

date_default_timezone_set('Africa/Algiers');
if (\App\Core\Config::installed()) {
    try {
        $tz = \App\Core\Settings::get('timezone', 'Africa/Algiers');
        if ($tz && in_array($tz, DateTimeZone::listIdentifiers(), true)) {
            date_default_timezone_set($tz);
        }
        \App\Services\Migrator::run();             // an installation made by an older version is brought up to date here
        \App\Services\EmployeeService::expireSuspensions();
    } catch (Throwable $e) {
        // database not reachable yet: the page that needs it will say so
    }
}
