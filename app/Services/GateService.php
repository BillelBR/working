<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Db;
use App\Core\Settings;

/**
 * The entrance camera: a QR badge, a face or a hand is shown to a camera wired to the guard's computer; the page sends what it saw
 * and this class decides who it is and records the punch. The pictures are never compared here: the browser sends numbers
 * (a 128-number face template, or finger proportions) and they are compared with the templates stored at enrolment.
 */
final class GateService
{
    public const FACE_LEN = 128;
    public const HAND_LEN = 24;
    public const FACE_MARGIN = 0.04;        // the best person must beat the second best by this much, or nobody is named
    public const HAND_MARGIN = 0.012;
    public const MAX_TEMPLATES = 10;
    private const PHOTO_KEEP_DAYS = 30;     // photos of tries that did not end in a punch

    // ---- QR badge ---------------------------------------------------------------------------------

    public static function badgePayload(array $emp): string
    {
        $code = (string) $emp['code'];
        $ver = (int) $emp['badge_ver'];
        return 'WKB1.' . $code . '.' . $ver . '.' . self::badgeMac((int) $emp['id'], $ver);
    }

    private static function badgeMac(int $id, int $ver): string
    {
        $mac = hash_hmac('sha256', 'badge:' . $id . ':' . $ver, Config::secret(), true);
        return substr(rtrim(strtr(base64_encode($mac), '+/', '-_'), '='), 0, 12);
    }

    /** @return ?array the employee row when the text is a genuine, current badge */
    public static function employeeFromBadge(string $text): ?array
    {
        if (!preg_match('/^WKB1\.([A-Za-z0-9_-]{1,30})\.(\d{1,9})\.([A-Za-z0-9_-]{12})$/', $text, $m)) {
            return null;
        }
        $emp = Db::one('SELECT id, code, first_name, last_name, status, status_note, badge_ver FROM employees WHERE code = ?', [$m[1]]);
        if (!$emp || (int) $emp['badge_ver'] !== (int) $m[2] || !hash_equals(self::badgeMac((int) $emp['id'], (int) $emp['badge_ver']), $m[3])) {
            return null;
        }
        return $emp;
    }

    // ---- templates and matching -------------------------------------------------------------------

    /** @return ?list<float> the numbers when the list is a plausible template of that length */
    public static function cleanVector(mixed $v, int $len, float $limit): ?array
    {
        if (!is_array($v) || count($v) !== $len) {
            return null;
        }
        $out = [];
        foreach ($v as $x) {
            if (!(is_int($x) || is_float($x) || (is_string($x) && is_numeric($x)))) {
                return null;
            }
            $f = (float) $x;
            if (!is_finite($f) || abs($f) > $limit) {
                return null;
            }
            $out[] = $f;
        }
        return $out;
    }

    private static function euclid(array $a, array $b): float
    {
        $s = 0.0;
        foreach ($a as $i => $x) {
            $d = $x - $b[$i];
            $s += $d * $d;
        }
        return sqrt($s);
    }

    /** Mean relative difference between two sets of proportions. */
    private static function relDiff(array $a, array $b): float
    {
        $s = 0.0;
        foreach ($a as $i => $x) {
            $m = (abs($x) + abs($b[$i])) / 2;
            $s += $m > 1e-9 ? abs($x - $b[$i]) / $m : 0.0;
        }
        return $s / count($a);
    }

    /**
     * The closest person and the next closest: every person is judged by the closest of their templates.
     * @param array<int, list<array{side:?string, vec:list<float>}>> $templates by employee id
     * @return array{emp:?int, dist:float, second:float}
     */
    public static function rank(string $kind, array $probe, array $templates, ?string $side = null): array
    {
        $best = [INF, null];
        $second = INF;
        foreach ($templates as $empId => $list) {
            $d = INF;
            foreach ($list as $t) {
                if ($kind === 'hand' && $side !== null && $t['side'] !== null && $t['side'] !== $side) {
                    continue;
                }
                $d = min($d, $kind === 'face' ? self::euclid($probe, $t['vec']) : self::relDiff($probe, $t['vec']));
            }
            if ($d < $best[0]) {
                $second = $best[0];
                $best = [$d, $empId];
            } elseif ($d < $second) {
                $second = $d;
            }
        }
        return ['emp' => $best[1] === null ? null : (int) $best[1], 'dist' => is_finite($best[0]) ? $best[0] : 9.9, 'second' => is_finite($second) ? $second : 9.9];
    }

    /**
     * Who is this? The best person is named only if close enough and clearly closer than the next person
     * (two look-alikes give "nobody", never a guess).
     * @return array{emp:?int, dist:float, second:float}
     */
    public static function match(string $kind, array $probe, array $templates, float $max, ?string $side = null): array
    {
        $r = self::rank($kind, $probe, $templates, $side);
        $margin = $kind === 'face' ? self::FACE_MARGIN : self::HAND_MARGIN;
        $named = $r['emp'] !== null && $r['dist'] <= $max && ($r['second'] - $r['dist']) >= $margin;
        return ['emp' => $named ? $r['emp'] : null, 'dist' => $r['dist'], 'second' => $r['second']];
    }

    /** @return array<int, list<array{side:?string, vec:list<float>}>> templates of every employee: a suspended person must be recognised to be told so */
    public static function templates(string $kind, ?int $exceptEmployee = null): array
    {
        $rows = Db::all(
            "SELECT b.employee_id, b.side, b.vec FROM biometrics b JOIN employees e ON e.id = b.employee_id WHERE b.kind = ?" . ($exceptEmployee ? ' AND b.employee_id <> ' . (int) $exceptEmployee : ''),
            [$kind]
        );
        $out = [];
        foreach ($rows as $r) {
            $vec = json_decode((string) $r['vec'], true);
            if (is_array($vec)) {
                $out[(int) $r['employee_id']][] = ['side' => $r['side'], 'vec' => array_map('floatval', $vec)];
            }
        }
        return $out;
    }

    // ---- the punch --------------------------------------------------------------------------------

    public static function deviceId(): int
    {
        $id = Db::val("SELECT id FROM devices WHERE serial = 'gate-camera'");
        if ($id) {
            return (int) $id;
        }
        Db::exec(
            "INSERT IGNORE INTO devices (name, brand, protocol, serial, location, approved, enabled, created_at) VALUES ('Entrance camera', 'Camera', 'other', 'gate-camera', NULL, 1, 1, ?)",
            [date('Y-m-d H:i:s')]
        );
        return (int) Db::val("SELECT id FROM devices WHERE serial = 'gate-camera'");
    }

    /** 0 = no proof of life, 1 = one random head turn, 2 = a turn to each side. */
    public static function livenessLevel(): int
    {
        return max(0, min(2, Settings::int('gate_liveness', 1)));
    }

    /** The page reports that the proof of life failed (a photo, or nobody moved): kept with the photo, no punch, nobody is named. */
    public static function failLiveness(string $method, ?string $photoDataUrl, ?int $userId): array
    {
        if (!in_array($method, ['face', 'hand'], true) || !self::enabled($method)) {
            return ['ok' => false, 'status' => 'disabled'];
        }
        self::log($method, 'notlive', null, null, self::savePhoto($photoDataUrl, 0), $userId, 0);
        return ['ok' => false, 'status' => 'notlive'];
    }

    public static function enabled(string $method): bool
    {
        return Settings::bool('gate_enabled') && Settings::bool('gate_' . $method);
    }

    /**
     * @param array{code?:string, vec?:mixed, side?:string} $in
     * @return array{ok:bool, status:string, name?:string, first?:string, direction?:string, time?:string, again?:string, score?:float, reason?:string}
     */
    public static function process(string $method, array $in, string $mode, ?string $photoDataUrl, ?int $userId, bool $live = false): array
    {
        if (!in_array($method, ['qr', 'face', 'hand'], true) || !self::enabled($method)) {
            return ['ok' => false, 'status' => 'disabled'];
        }
        // a brake: a door sees a few failures at most; hundreds in a few minutes is somebody (or something) guessing
        if ($userId !== null && (int) Db::val("SELECT COUNT(*) FROM gate_log WHERE user_id = ? AND result IN ('unknown', 'notlive') AND at >= ?", [$userId, date('Y-m-d H:i:s', time() - 300)]) >= 40) {
            return ['ok' => false, 'status' => 'refused'];
        }
        // a face or a hand is accepted only after the proof of life (the page does it; an old page without it is refused)
        if ($method !== 'qr' && self::livenessLevel() > 0 && !$live) {
            return ['ok' => false, 'status' => 'refused'];
        }
        $emp = null;
        $score = null;
        if ($method === 'qr') {
            $emp = self::employeeFromBadge(mb_substr((string) ($in['code'] ?? ''), 0, 80));
        } else {
            $isFace = $method === 'face';
            $vec = self::cleanVector($in['vec'] ?? null, $isFace ? self::FACE_LEN : self::HAND_LEN, $isFace ? 5.0 : 20.0);
            if ($vec === null) {
                return ['ok' => false, 'status' => 'refused'];
            }
            $side = ($in['side'] ?? '') === 'left' ? 'left' : (($in['side'] ?? '') === 'right' ? 'right' : null);
            $max = (float) Settings::get($isFace ? 'gate_face_distance' : 'gate_hand_distance');
            $res = self::match($method, $vec, self::templates($method), $max > 0 ? $max : ($isFace ? 0.50 : 0.035), $side);
            $score = round($res['dist'], 4);
            if ($res['emp'] !== null) {
                $emp = Db::one('SELECT id, code, first_name, last_name, status, status_note FROM employees WHERE id = ?', [$res['emp']]);
            }
        }

        $photo = self::savePhoto($photoDataUrl, $emp ? (int) $emp['id'] : 0);
        if ($emp === null) {
            self::log($method, 'unknown', null, $score, $photo, $userId, $method === 'qr' ? null : (int) $live);
            return ['ok' => false, 'status' => 'unknown', 'score' => $score];
        }
        $name = trim($emp['first_name'] . ' ' . $emp['last_name']);
        if ($emp['status'] !== 'active') {                     // suspended or left: no punch, a clear answer, and a trace (with the photo) for HR
            $why = $emp['status'] === 'suspended' ? 'suspended' : 'left';
            self::log($method, $why, (int) $emp['id'], $score, $photo, $userId, $method === 'qr' ? null : (int) $live);
            return ['ok' => false, 'status' => $why, 'name' => $name, 'first' => $emp['first_name']];
        }

        $now = time();
        $dedupe = Settings::int('dedupe_minutes', 5);
        $last = Db::one('SELECT punched_at, direction FROM punches WHERE employee_id = ? AND punched_at >= ? ORDER BY punched_at DESC LIMIT 1', [$emp['id'], date('Y-m-d H:i:s', $now - 18 * 3600)]);
        if ($last && $now - strtotime($last['punched_at']) < $dedupe * 60) {
            self::log($method, 'duplicate', (int) $emp['id'], $score, null, $userId, $method === 'qr' ? null : (int) $live);
            self::dropPhoto($photo);
            return ['ok' => false, 'status' => 'duplicate', 'name' => $name, 'first' => $emp['first_name'], 'again' => date('H:i', strtotime($last['punched_at']))];
        }
        $direction = $mode === 'in' || $mode === 'out' ? $mode : (($last && $last['direction'] === 'in') ? 'out' : 'in');

        $meta = ['gate' => $method];
        if ($score !== null) {
            $meta['score'] = $score;
        }
        if ($photo !== null) {
            $meta['selfie'] = $photo;
        }
        $res = PunchService::record($emp['code'], $now, self::deviceId(), ['qr' => 'card', 'face' => 'face', 'hand' => 'palm'][$method], $direction, $meta, $userId);
        if (!$res['inserted']) {
            self::dropPhoto($photo);
            return ['ok' => false, 'status' => 'duplicate', 'name' => $name, 'first' => $emp['first_name'], 'again' => date('H:i', $now)];
        }
        self::log($method, 'ok', (int) $emp['id'], $score, $photo, $userId, $method === 'qr' ? null : (int) $live);
        return ['ok' => true, 'status' => 'ok', 'name' => $name, 'first' => $emp['first_name'], 'direction' => $direction, 'time' => date('H:i', $now), 'score' => $score];
    }

    // ---- enrolment --------------------------------------------------------------------------------

    /**
     * Replaces the templates of one kind for one employee.
     * @param list<mixed> $vectors
     * @return array{ok:bool, error?:string, other?:string, saved?:int}
     */
    public static function enroll(int $employeeId, string $kind, array $vectors, ?string $side, ?int $userId, bool $live = false): array
    {
        if (!in_array($kind, ['face', 'hand'], true)) {
            return ['ok' => false, 'error' => 'gate.err_bad_data'];
        }
        if (!$live && self::livenessLevel() > 0) {                // a template must come from a live person, not from a photo
            return ['ok' => false, 'error' => 'gate.err_not_live'];
        }
        $len = $kind === 'face' ? self::FACE_LEN : self::HAND_LEN;
        $clean = [];
        foreach (array_slice($vectors, 0, self::MAX_TEMPLATES) as $v) {
            $c = self::cleanVector($v, $len, $kind === 'face' ? 5.0 : 20.0);
            if ($c === null) {
                return ['ok' => false, 'error' => 'gate.err_bad_data'];
            }
            $clean[] = $c;
        }
        if (count($clean) < 3) {
            return ['ok' => false, 'error' => 'gate.err_few_samples'];
        }
        if (!Db::val('SELECT id FROM employees WHERE id = ?', [$employeeId])) {
            return ['ok' => false, 'error' => 'gate.err_bad_data'];
        }
        $side = $kind === 'hand' ? ($side === 'left' ? 'left' : 'right') : null;
        // the same person must not be enrolled under two names (and a wrong employee must not be picked by mistake)
        $others = self::templates($kind, $employeeId);
        $max = (float) Settings::get($kind === 'face' ? 'gate_face_distance' : 'gate_hand_distance');
        foreach ($clean as $v) {
            $r = self::rank($kind, $v, $others, $side);
            if ($r['emp'] !== null && $r['dist'] <= ($max > 0 ? $max : ($kind === 'face' ? 0.50 : 0.035))) {
                $row = Db::one('SELECT first_name, last_name FROM employees WHERE id = ?', [$r['emp']]);
                return ['ok' => false, 'error' => 'gate.err_already', 'other' => $row ? trim($row['first_name'] . ' ' . $row['last_name']) : ''];
            }
        }
        Db::exec('DELETE FROM biometrics WHERE employee_id = ? AND kind = ?', [$employeeId, $kind]);
        foreach ($clean as $v) {
            Db::exec('INSERT INTO biometrics (employee_id, kind, side, vec, live, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$employeeId, $kind, $side, json_encode(array_map(static fn (float $x): float => round($x, 5), $v)), (int) $live, $userId, date('Y-m-d H:i:s')]);
        }
        return ['ok' => true, 'saved' => count($clean)];
    }

    // ---- log and photos ---------------------------------------------------------------------------

    private static function log(string $method, string $result, ?int $empId, ?float $score, ?string $photo, ?int $userId, ?int $live = null): void
    {
        Db::exec('INSERT INTO gate_log (at, method, result, employee_id, score, photo, live, user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [date('Y-m-d H:i:s'), $method, $result, $empId, $score, $photo, $live, $userId]);
        self::prune();
    }

    private static function savePhoto(?string $dataUrl, int $empId): ?string
    {
        if (!Settings::bool('gate_photo') || $dataUrl === null || $dataUrl === '') {
            return null;
        }
        $bin = ClockService::decodeSelfie($dataUrl);
        return $bin === null ? null : ClockService::saveSelfie($bin, $empId, time());
    }

    private static function dropPhoto(?string $rel): void
    {
        if ($rel !== null && preg_match('#^\d{4}-\d{2}/[A-Za-z0-9._-]+\.jpg$#', $rel)) {
            @unlink(ROOT . '/storage/selfies/' . $rel);
        }
    }

    /** Photos of tries that did not end in a punch are not kept for ever: once a day, those older than 30 days are deleted. */
    private static function prune(): void
    {
        $today = date('Y-m-d');
        if (Settings::get('gate_pruned') === $today) {
            return;
        }
        Settings::set('gate_pruned', $today);
        $old = Db::all("SELECT id, photo FROM gate_log WHERE result <> 'ok' AND photo IS NOT NULL AND at < ? LIMIT 2000", [date('Y-m-d H:i:s', time() - self::PHOTO_KEEP_DAYS * 86400)]);
        foreach ($old as $r) {
            self::dropPhoto((string) $r['photo']);
            Db::exec('UPDATE gate_log SET photo = NULL WHERE id = ?', [$r['id']]);
        }
        Db::exec('DELETE FROM gate_log WHERE at < ?', [date('Y-m-d H:i:s', time() - 400 * 86400)]);
    }
}
