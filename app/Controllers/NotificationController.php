<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\View;
use App\Services\NotificationService;

final class NotificationController
{
    /** The inbox. What was new when it opened stays marked as new on screen; everything counts as read afterwards. */
    public static function index(): void
    {
        $uid = (int) Auth::id();
        NotificationService::sweep(true);
        $seen = NotificationService::seenId($uid);
        $items = NotificationService::recent(100);
        NotificationService::markSeen($uid);
        View::render('notifications/index', ['title' => t('notif.title'), 'active' => '', 'items' => $items, 'seen' => $seen]);
    }

    /** Asked by every page now and then: how many are unread, and the new ones since the last one this browser showed. */
    public static function poll(): void
    {
        $uid = (int) Auth::id();
        NotificationService::sweep();
        $after = max(0, (int) qs('after'));
        $fresh = [];
        foreach (array_reverse(NotificationService::recent(5, $after)) as $n) {
            $fresh[] = ['id' => $n['id'], 'level' => $n['level'], 'text' => $n['text'], 'link' => url($n['link'])];
        }
        $last = NotificationService::recent(1);
        json_out(['ok' => true, 'unread' => NotificationService::unread($uid), 'last' => $last ? $last[0]['id'] : 0, 'fresh' => $fresh]);
    }

    public static function seen(): void
    {
        NotificationService::markSeen((int) Auth::id());
        json_out(['ok' => true]);
    }
}
