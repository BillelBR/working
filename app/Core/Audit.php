<?php
declare(strict_types=1);

namespace App\Core;

/** Who changed what and when. Written for every change that touches people, time, money or access. */
final class Audit
{
    public static function log(string $action, ?string $entity = null, string|int|null $entityId = null, array $details = []): void
    {
        try {
            if (Auth::id() === null && EmployeeAuth::id() !== null) {
                $details['by_employee'] = EmployeeAuth::id();          // the person who did it signed in to the portal, not to the back office
            }
            Db::exec(
                'INSERT INTO audit_log (user_id, action, entity, entity_id, details, ip, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [Auth::id(), $action, $entity, $entityId === null ? null : (string) $entityId,
                    $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null, client_ip() ?: null, date('Y-m-d H:i:s')]
            );
        } catch (\Throwable $e) {
            error_log('audit failed: ' . $e->getMessage());
        }
    }
}
