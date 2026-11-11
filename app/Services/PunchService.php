<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;

/** The one door for punches: the web clock page, the devices and the file import all end here. */
final class PunchService
{
    public const METHODS = ['finger', 'face', 'palm', 'card', 'pin', 'web', 'manual', 'import', 'other'];

    /** "007" and "7" are the same number. */
    public static function normalizeCode(string $code): string
    {
        $code = trim($code);
        return ctype_digit($code) ? (ltrim($code, '0') === '' ? '0' : ltrim($code, '0')) : $code;
    }

    public static function findEmployeeId(string $code): ?int
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }
        $id = Db::val('SELECT id FROM employees WHERE code = ?', [$code]);
        if (!$id && ctype_digit($code)) {
            // devices send "7", the file may say "007"
            $id = Db::val("SELECT id FROM employees WHERE code REGEXP '^[0-9]+$' AND CAST(code AS UNSIGNED) = ? LIMIT 1", [(int) $code]);
        }
        return $id ? (int) $id : null;
    }

    /** A punch time must be real: after 2000 and not more than a day ahead of the server clock. */
    public static function plausible(int $ts): bool
    {
        return $ts >= 946684800 && $ts <= time() + 86400;
    }

    /**
     * @return array{inserted:bool, employee_id:?int, id:int, reason:string}
     */
    public static function record(string $code, int $ts, int $deviceId, string $method, string $direction = 'unknown', array $meta = [], ?int $createdBy = null, bool $recalc = true): array
    {
        $code = mb_substr(trim($code), 0, 30);
        if ($code === '' || !self::plausible($ts)) {
            return ['inserted' => false, 'employee_id' => null, 'id' => 0, 'reason' => 'invalid'];
        }
        $method = in_array($method, self::METHODS, true) ? $method : 'other';
        $direction = in_array($direction, ['in', 'out', 'unknown'], true) ? $direction : 'unknown';
        $empId = self::findEmployeeId($code);
        if ($empId !== null && !in_array($method, ['manual', 'import'], true) && Db::val('SELECT status FROM employees WHERE id = ?', [$empId]) !== 'active') {
            return ['inserted' => false, 'employee_id' => $empId, 'id' => 0, 'reason' => 'inactive'];
        }
        $st = Db::q(
            'INSERT IGNORE INTO punches (employee_id, device_user_id, punched_at, device_id, direction, method, meta, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$empId, $code, date('Y-m-d H:i:s', $ts), $deviceId, $direction, $method,
                $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null, $createdBy, date('Y-m-d H:i:s')]
        );
        if ($st->rowCount() === 0) {
            return ['inserted' => false, 'employee_id' => $empId, 'id' => 0, 'reason' => 'duplicate'];
        }
        $id = (int) Db::pdo()->lastInsertId();
        if ($recalc && $empId !== null) {
            self::recalcAround($empId, [$ts]);
        }
        return ['inserted' => true, 'employee_id' => $empId, 'id' => $id, 'reason' => ''];
    }

    /**
     * Many punches from one device or file: one recalculation per employee at the end.
     * @param array<int, array{code:string, ts:int, method?:string, direction?:string}> $rows
     * @return array{inserted:int, duplicates:int, invalid:int, unmatched:int}
     */
    public static function recordMany(array $rows, int $deviceId, string $defaultMethod = 'other'): array
    {
        $sum = ['inserted' => 0, 'duplicates' => 0, 'invalid' => 0, 'unmatched' => 0];
        $touched = [];
        foreach ($rows as $row) {
            $res = self::record((string) $row['code'], (int) $row['ts'], $deviceId, $row['method'] ?? $defaultMethod, $row['direction'] ?? 'unknown', [], null, false);
            if ($res['inserted']) {
                $sum['inserted']++;
                if ($res['employee_id'] === null) {
                    $sum['unmatched']++;
                } else {
                    $touched[$res['employee_id']][] = (int) $row['ts'];
                }
            } elseif ($res['reason'] === 'duplicate') {
                $sum['duplicates']++;
            } else {
                $sum['invalid']++;
            }
        }
        foreach ($touched as $empId => $times) {
            self::recalcAround($empId, $times);
        }
        return $sum;
    }

    /** Recalculates the days a set of punch times can belong to (the day before as well: night shifts). */
    public static function recalcAround(int $employeeId, array $times): void
    {
        $min = min($times);
        $max = max($times);
        AttendanceService::recalcRange($employeeId, date('Y-m-d', $min - 86400), date('Y-m-d', $max));
    }

    /** Links punches that were stored before their employee existed. Returns how many were linked. */
    public static function relink(): int
    {
        $rows = Db::all(
            "SELECT p.id, p.punched_at, e.id AS emp
               FROM punches p
               JOIN employees e ON (e.code = p.device_user_id OR (p.device_user_id REGEXP '^[0-9]+\$' AND e.code REGEXP '^[0-9]+\$' AND CAST(e.code AS UNSIGNED) = CAST(p.device_user_id AS UNSIGNED)))
              WHERE p.employee_id IS NULL"
        );
        $byEmp = [];
        foreach ($rows as $r) {
            Db::exec('UPDATE punches SET employee_id = ? WHERE id = ? AND employee_id IS NULL', [$r['emp'], $r['id']]);
            $byEmp[(int) $r['emp']][] = strtotime($r['punched_at']);
        }
        foreach ($byEmp as $empId => $times) {
            self::recalcAround($empId, $times);
        }
        return count($rows);
    }
}
