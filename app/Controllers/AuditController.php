<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Db;
use App\Core\View;

final class AuditController
{
    public static function index(): void
    {
        $page = max(1, (int) qs('page', '1'));
        $action = qs('action');
        $where = '';
        $args = [];
        if ($action !== '') {
            $where = ' WHERE l.action LIKE ?';
            $args[] = addcslashes($action, '%_\\') . '%';
        }
        $total = (int) Db::val('SELECT COUNT(*) FROM audit_log l' . $where, $args);
        $rows = Db::all(
            'SELECT l.*, u.username FROM audit_log l LEFT JOIN users u ON u.id = l.user_id' . $where . ' ORDER BY l.id DESC LIMIT 100 OFFSET ' . (($page - 1) * 100),
            $args
        );
        View::render('audit/index', ['title' => t('nav.audit'), 'active' => 'audit', 'rows' => $rows, 'page' => $page, 'pages' => max(1, (int) ceil($total / 100)), 'action' => $action]);
    }
}
