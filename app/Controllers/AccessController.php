<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Db;
use App\Core\I18n;
use App\Core\Settings;
use App\Core\View;
use App\Services\AccessService;

/** Opening the access of employees (portal and web clock) and sending them the message with the link and the login. */
final class AccessController
{
    public static function index(): void
    {
        $rows = Db::all(
            "SELECT id, code, first_name, last_name, phone, pin_hash IS NOT NULL AS has_pin, pin_temp FROM employees WHERE status = 'active'
              ORDER BY (pin_hash IS NULL) DESC, first_name, last_name LIMIT 500"
        );
        $cc = (string) Settings::get('phone_country', '213');
        foreach ($rows as &$r) {
            $r['intl'] = phone_international((string) $r['phone'], $cc);
        }
        unset($r);
        View::render('access/index', ['title' => t('access.title'), 'active' => 'employees', 'rows' => $rows, 'base' => ClockController::publicBase(), 'local' => AccessService::linkIsLocal(), 'portal' => Settings::bool('portal_enabled')]);
    }

    /** Makes a new PIN and goes to the message. */
    public static function send(): void
    {
        $id = (int) post('id');
        if (AccessService::issue($id) === null) {
            flash('err', t('access.err'));
            redirect('employees/access');
        }
        redirect('employees/access/message?id=' . $id);
    }

    public static function message(): void
    {
        $id = (int) qs('id');
        $emp = Db::one("SELECT id, code, first_name, last_name, phone FROM employees WHERE id = ? AND status = 'active'", [$id]);
        if (!$emp) {
            redirect('employees/access');
        }
        $lang = isset(I18n::LANGS[qs('lang')]) ? qs('lang') : (string) Settings::get('default_lang', 'ar');
        $pin = AccessService::recentPin($id);
        $text = $pin !== null ? AccessService::message($emp, $pin, $lang) : '';
        View::render('access/message', [
            'title' => t('access.title'), 'active' => 'employees', 'e' => $emp, 'pin' => $pin, 'text' => $text, 'lang' => $lang,
            'links' => $pin !== null ? AccessService::links($emp, $text) : ['wa' => null, 'sms' => null], 'local' => AccessService::linkIsLocal(), 'base' => ClockController::publicBase(),
            'portal' => Settings::bool('portal_enabled'),
        ]);
    }
}
