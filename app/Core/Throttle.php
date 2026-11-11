<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Limits on guessing (sign-in, PIN, ...). The attempt is written FIRST and counted afterwards, so a burst of parallel requests cannot all
 * pass the check; an attempt over the limit is refused without even testing the password (and does not extend the lock). The key is the
 * person (employee id or user name), not the text typed, so "7", "07" and "007" share the same tries. A success clears that person's
 * tries only: it never clears the tries of the address, which is what stops someone alternating guesses with a login of their own.
 */
final class Throttle
{
    /** @return bool true = the attempt may be tested */
    public static function enter(string $key, string $ip, string $family, int $maxKey, int $maxIp, int $minutes): bool
    {
        $now = date('Y-m-d H:i:s');
        $id = Db::insert('INSERT INTO login_attempts (ip, username, attempted_at) VALUES (?, ?, ?)', [$ip, mb_substr($key, 0, 60), $now]);
        $since = date('Y-m-d H:i:s', time() - $minutes * 60);
        $byKey = (int) Db::val('SELECT COUNT(*) FROM login_attempts WHERE username = ? AND attempted_at >= ?', [mb_substr($key, 0, 60), $since]);
        $byIp = (int) Db::val('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND username LIKE ? AND attempted_at >= ?', [$ip, $family . '%', $since]);
        if ($byKey > $maxKey || $byIp > $maxIp) {
            Db::exec('DELETE FROM login_attempts WHERE id = ?', [$id]);
            return false;
        }
        return true;
    }

    /** The right secret was given: forget the tries of this person. */
    public static function clear(string $key): void
    {
        Db::exec('DELETE FROM login_attempts WHERE username = ?', [mb_substr($key, 0, 60)]);
    }

    public static function purge(): void
    {
        Db::exec('DELETE FROM login_attempts WHERE attempted_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
    }
}
