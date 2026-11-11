<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\View;
use App\Services\Installer;

final class InstallController
{
    private static function guard(): void
    {
        // before the first run the wizard creates the administrator: only somebody at this computer may do it, not anybody on the network
        $ip = client_ip();
        if (!in_array($ip, ['127.0.0.1', '::1'], true) && $ip !== ($_SERVER['SERVER_ADDR'] ?? '')) {
            http_response_code(403);
            View::render('error', ['code' => 403, 'message' => t('install.err_local'), 'title' => '403'], 'layout_plain');
            exit;
        }
        if (Config::installed()) {
            http_response_code(404);
            View::render('error', ['code' => 404, 'message' => t('error.404'), 'title' => '404'], 'layout_plain');
            exit;
        }
    }

    public static function form(): void
    {
        self::guard();
        $needs = [];
        foreach (['pdo_mysql', 'mbstring', 'openssl'] as $ext) {
            if (!extension_loaded($ext)) {
                $needs[] = $ext;
            }
        }
        View::render('install/form', ['title' => t('install.title'), 'v' => [], 'error' => '', 'detail' => '', 'missing' => $needs, 'writable' => is_writable(dirname(Config::path())) && is_writable(ROOT . '/storage')], 'layout_plain');
    }

    public static function run(): void
    {
        self::guard();
        $in = [
            'db_host' => post('db_host'), 'db_port' => post('db_port'), 'db_user' => post('db_user'), 'db_pass' => (string) ($_POST['db_pass'] ?? ''),
            'db_name' => post('db_name'), 'company' => post('company'), 'lang' => post('lang'), 'timezone' => post('timezone'),
            'admin_user' => post('admin_user'), 'admin_name' => post('admin_name'), 'admin_pass' => (string) ($_POST['admin_pass'] ?? ''), 'demo' => post('demo') === '1',
        ];
        if (($_POST['admin_pass2'] ?? '') !== $in['admin_pass']) {
            self::again($in, 'install.err_match', '');
            return;
        }
        $res = Installer::run($in);
        if (!$res['ok']) {
            self::again($in, $res['error'], $res['detail']);
            return;
        }
        flash('ok', t('install.done'));
        redirect('login');
    }

    private static function again(array $in, string $error, string $detail): void
    {
        unset($in['db_pass'], $in['admin_pass']);
        http_response_code(422);
        View::render('install/form', ['title' => t('install.title'), 'v' => $in, 'error' => t($error), 'detail' => $detail, 'missing' => [], 'writable' => true], 'layout_plain');
    }
}
