<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Db;
use App\Core\I18n;
use App\Core\Settings;
use PDO;
use Throwable;

/** First-run setup, used by the web wizard (/install) and by bin/install.php. */
final class Installer
{
    /**
     * @param array{db_host?:string, db_port?:string, db_user?:string, db_pass?:string, db_name?:string, company?:string, lang?:string, timezone?:string, admin_user?:string, admin_name?:string, admin_pass?:string, demo?:bool} $in
     * @return array{ok:bool, error:string, detail:string}
     */
    public static function run(array $in): array
    {
        if (Config::installed()) {
            return self::fail('install.err_done');
        }
        $db = [
            'host' => trim($in['db_host'] ?? '') ?: '127.0.0.1',
            'port' => (int) (($in['db_port'] ?? '') ?: 3306),
            'user' => trim($in['db_user'] ?? '') ?: 'root',
            'pass' => (string) ($in['db_pass'] ?? ''),
            'name' => trim($in['db_name'] ?? '') ?: 'attendance',
        ];
        $lang = isset(I18n::LANGS[$in['lang'] ?? '']) ? $in['lang'] : 'ar';
        $tz = in_array($in['timezone'] ?? '', \DateTimeZone::listIdentifiers(), true) ? $in['timezone'] : 'Africa/Algiers';
        $company = trim($in['company'] ?? '');
        $adminUser = trim($in['admin_user'] ?? '');
        $adminName = trim($in['admin_name'] ?? '') ?: $adminUser;
        $adminPass = (string) ($in['admin_pass'] ?? '');

        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $db['name'])) {
            return self::fail('install.err_dbname');
        }
        if ($company === '' || mb_strlen($company) > 120) {
            return self::fail('install.err_company');
        }
        if (!preg_match('/^[A-Za-z0-9_.@-]{3,60}$/', $adminUser)) {
            return self::fail('install.err_user');
        }
        if (mb_strlen($adminPass) < 8) {
            return self::fail('install.err_password');
        }

        try {
            $server = Db::connect($db, false);
        } catch (Throwable $e) {
            return self::fail('install.err_connect', $e->getMessage());
        }
        try {
            $server->exec('CREATE DATABASE IF NOT EXISTS `' . $db['name'] . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $pdo = Db::connect($db);
            Db::use($pdo);
            if (self::tableExists($pdo, 'users') && (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
                return self::fail('install.err_exists');
            }
            self::applySchema($pdo);

            $now = date('Y-m-d H:i:s');
            $secret = bin2hex(random_bytes(32));
            foreach ([
                'company_name' => $company, 'default_lang' => $lang, 'timezone' => $tz, 'payroll_start' => date('Y-m'),
                'statement_seq' => '0', 'schema_version' => (string) Migrator::LATEST,
            ] as $k => $v) {
                $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')->execute([$k, $v]);
            }
            $pdo->prepare('INSERT INTO users (username, full_name, password_hash, role, lang, active, created_at) VALUES (?, ?, ?, \'admin\', ?, 1, ?)')
                ->execute([$adminUser, $adminName, password_hash($adminPass, PASSWORD_DEFAULT), $lang, $now]);

            I18n::init($lang);
            date_default_timezone_set($tz);
            Settings::forget();
            self::seedBasics();
            if (!empty($in['demo'])) {
                self::seedDemo();
            }
            self::writeConfig($db, $secret);
        } catch (Throwable $e) {
            return self::fail('install.err_failed', $e->getMessage());
        }
        return ['ok' => true, 'error' => '', 'detail' => ''];
    }

    private static function fail(string $key, string $detail = ''): array
    {
        return ['ok' => false, 'error' => $key, 'detail' => $detail];
    }

    private static function tableExists(PDO $pdo, string $table): bool
    {
        $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
        $st->execute([$table]);
        return (int) $st->fetchColumn() > 0;
    }

    private static function applySchema(PDO $pdo): void
    {
        $sql = (string) file_get_contents(ROOT . '/database/schema.sql');
        $sql = preg_replace('/--[^\r\n]*/', '', $sql) ?? $sql;
        foreach (explode(';', $sql) as $stmt) {
            $stmt = trim($stmt);
            if ($stmt !== '') {
                $pdo->exec($stmt);
            }
        }
    }

    private static function writeConfig(array $db, string $secret): void
    {
        $dir = dirname(Config::path());
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $php = "<?php\n// Written by the installer. Keep this file private: it holds the database password and the secret that signs the QR codes.\nreturn " . var_export(['db' => $db, 'secret' => $secret], true) . ";\n";
        if (file_put_contents(Config::path(), $php) === false) {
            throw new \RuntimeException('cannot write ' . Config::path());
        }
    }

    /** A first shift and the fixed-date public holidays of Algeria for last year, this year and next year. */
    private static function seedBasics(): void
    {
        Db::exec(
            'INSERT INTO shifts (name, start_time, end_time, break_minutes, grace_late, grace_early, workdays, overtime_enabled, overtime_min, color, active) VALUES (?, ?, ?, 60, 10, 0, ?, 1, 30, ?, 1)',
            [t('seed.shift_day'), '08:00:00', '16:00:00', '0,1,2,3,4', '#4f46e5']
        );
        $y = (int) date('Y');
        $fixed = ['01-01' => 'holiday.new_year', '01-12' => 'holiday.yennayer', '05-01' => 'holiday.labour', '07-05' => 'holiday.independence', '11-01' => 'holiday.revolution'];
        foreach ([$y - 1, $y, $y + 1] as $year) {
            foreach ($fixed as $md => $key) {
                Db::exec('INSERT IGNORE INTO holidays (holiday_date, name) VALUES (?, ?)', [$year . '-' . $md, t($key)]);
            }
        }
    }

    /** Fake company so that every page has something to show. PIN of every demo employee: 1234. */
    private static function seedDemo(): void
    {
        mt_srand(42);
        $now = date('Y-m-d H:i:s');
        $deps = [];
        foreach (['Administration', 'Production', 'Commercial'] as $d) {
            Db::exec('INSERT INTO departments (name) VALUES (?)', [$d]);
            $deps[] = (int) Db::pdo()->lastInsertId();
        }
        $shiftDay = (int) Db::val('SELECT id FROM shifts ORDER BY id LIMIT 1');
        Db::exec(
            'INSERT INTO shifts (name, start_time, end_time, break_minutes, grace_late, grace_early, workdays, overtime_enabled, overtime_min, color, active) VALUES (?, ?, ?, 0, 10, 0, ?, 1, 30, ?, 1)',
            [t('seed.shift_night'), '22:00:00', '06:00:00', '0,1,2,3,4', '#0891b2']
        );
        $shiftNight = (int) Db::pdo()->lastInsertId();

        $people = [
            ['Karim', 'Benali', 'Manager', 0], ['Amina', 'Haddad', 'Accountant', 0], ['Youcef', 'Mansouri', 'Technician', 1], ['Sara', 'Bouzid', 'Operator', 1],
            ['Mohamed', 'Cherif', 'Operator', 1], ['Lina', 'Meziane', 'Sales representative', 2], ['Walid', 'Hamdi', 'Driver', 2], ['Nour', 'Belkacem', 'Secretary', 0],
            ['Rachid', 'Khelifi', 'Technician', 1], ['Imane', 'Ferhat', 'Sales representative', 2], ['Samir', 'Taleb', 'Security', 1], ['Meriem', 'Aouadi', 'HR assistant', 0],
        ];
        $pin = password_hash('1234', PASSWORD_DEFAULT);
        $ids = [];
        foreach ($people as $i => [$first, $last, $pos, $dep]) {
            $code = (string) ($i + 1);
            $salary = 40000 + mt_rand(0, 10) * 5000;
            Db::exec(
                'INSERT INTO employees (code, first_name, last_name, department_id, position, phone, hire_date, shift_id, base_salary, pin_hash, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'active\', ?, ?)',
                [$code, $first, $last, $deps[$dep], $pos, '0555 00 00 ' . str_pad($code, 2, '0', STR_PAD_LEFT), date('Y-m-d', strtotime('-' . mt_rand(60, 900) . ' days')),
                    $i === 10 ? $shiftNight : $shiftDay, $salary, $pin, $now, $now]
            );
            $ids[$code] = (int) Db::pdo()->lastInsertId();
        }

        $rows = [];
        $today = date('Y-m-d');
        for ($back = 20; $back >= 0; $back--) {
            $date = date('Y-m-d', strtotime("-$back days"));
            if (Db::val('SELECT 1 FROM holidays WHERE holiday_date = ?', [$date])) {
                continue;
            }
            $dow = (int) date('w', strtotime($date));
            foreach ($ids as $key => $empId) {
                $code = (string) $key;                                          // PHP turns numeric array keys into integers
                $night = $code === '11';
                if (!in_array($dow, [0, 1, 2, 3, 4], true)) {
                    continue;
                }
                $roll = mt_rand(1, 100);
                if ($roll <= 6 && $date !== $today) {
                    continue;                                                  // absent
                }
                $start = $night ? '22:00' : '08:00';
                $arrive = strtotime("$date $start") + (mt_rand(1, 100) <= 18 ? mt_rand(11, 45) : mt_rand(-12, 8)) * 60;
                $endBase = $night ? strtotime("$date 06:00 +1 day") : strtotime("$date 16:00");
                $leave = $endBase + (mt_rand(1, 100) <= 10 ? -mt_rand(20, 90) : (mt_rand(1, 100) <= 15 ? mt_rand(35, 110) : mt_rand(-3, 12))) * 60;
                if ($date === $today) {
                    if ($arrive > time() || mt_rand(1, 100) <= 25) {
                        continue;
                    }
                    $rows[] = ['code' => $code, 'ts' => $arrive, 'method' => 'finger'];
                    continue;
                }
                $rows[] = ['code' => $code, 'ts' => $arrive, 'method' => mt_rand(0, 1) ? 'finger' : 'face'];
                if (mt_rand(1, 100) > 3) {
                    $rows[] = ['code' => $code, 'ts' => $leave, 'method' => 'finger'];
                }
            }
        }
        $rows[] = ['code' => '99', 'ts' => strtotime('-1 day 08:03'), 'method' => 'finger'];   // a punch from somebody not yet created
        $rows = array_values(array_filter($rows, static fn (array $r): bool => $r['ts'] <= time()));
        PunchService::recordMany($rows, 0);

        Db::exec('INSERT INTO leaves (employee_id, type, start_date, end_date, status, reason, created_at) VALUES (?, \'sick\', ?, ?, \'approved\', \'\', ?)',
            [$ids['4'], date('Y-m-d', strtotime('-9 days')), date('Y-m-d', strtotime('-8 days')), $now]);
        AttendanceService::recalcAll(date('Y-m-d', strtotime('-21 days')), date('Y-m-d'), true);

        Settings::set('payroll_start', date('Y-m', strtotime('-2 months')));
        PayrollService::generateDue();
    }
}
