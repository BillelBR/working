<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use App\Core\Settings;

/**
 * Brings an installation made with an older version up to date. database/schema.sql always describes the LATEST structure
 * (fresh installs get it directly); an old database is changed here, step by step, when the first request arrives after an update.
 * Every step checks before it changes, so running one twice does no harm.
 */
final class Migrator
{
    public const LATEST = 7;

    public static function run(): void
    {
        if (Settings::int('schema_version', 1) >= self::LATEST) {
            return;
        }
        Db::val("SELECT GET_LOCK('wk_migrate', 10)");
        try {
            Settings::forget();
            for ($v = Settings::int('schema_version', 1) + 1; $v <= self::LATEST; $v++) {
                $step = 'step' . $v;
                self::$step();
                Settings::set('schema_version', (string) $v);
            }
        } finally {
            Db::val("SELECT RELEASE_LOCK('wk_migrate')");
        }
    }

    private static function hasColumn(string $table, string $column): bool
    {
        return (int) Db::val('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', [$table, $column]) > 0;
    }

    private static function hasIndex(string $table, string $index): bool
    {
        return (int) Db::val('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?', [$table, $index]) > 0;
    }

    /** 7: filters saved by each person, and the notifications inbox. */
    private static function step7(): void
    {
        if (!self::hasColumn('users', 'notif_seen_id')) {
            Db::pdo()->exec('ALTER TABLE users ADD COLUMN notif_seen_id BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER last_login');
        }
        Db::pdo()->exec("CREATE TABLE IF NOT EXISTS saved_views (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, page VARCHAR(30) NOT NULL, name VARCHAR(60) NOT NULL,
            query VARCHAR(500) NOT NULL, created_at DATETIME NOT NULL, UNIQUE KEY uq_view_name (user_id, page, name),
            CONSTRAINT fk_view_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        Db::pdo()->exec("CREATE TABLE IF NOT EXISTS notifications (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(30) NOT NULL, level VARCHAR(5) NOT NULL DEFAULT 'info', dedupe VARCHAR(80) NOT NULL,
            params VARCHAR(500) NULL, link VARCHAR(120) NULL, created_at DATETIME NOT NULL, UNIQUE KEY uq_notif_dedupe (dedupe), KEY ix_notif_time (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    /** 6: proof of life (a photo held in front of the camera must not work). */
    private static function step6(): void
    {
        if (!self::hasColumn('biometrics', 'live')) {
            Db::pdo()->exec('ALTER TABLE biometrics ADD COLUMN live TINYINT(1) NOT NULL DEFAULT 0 AFTER vec');
        }
        if (!self::hasColumn('gate_log', 'live')) {
            Db::pdo()->exec('ALTER TABLE gate_log ADD COLUMN live TINYINT(1) NULL AFTER photo');
        }
    }

    /** 5: when a badge was printed (to fill A4 sheets without waste) and the temporary PIN of an access message. */
    private static function step5(): void
    {
        foreach (['badge_printed_at' => 'DATETIME NULL AFTER badge_ver', 'pin_temp' => 'DATETIME NULL AFTER badge_printed_at'] as $col => $def) {
            if (!self::hasColumn('employees', $col)) {
                Db::pdo()->exec('ALTER TABLE employees ADD COLUMN ' . $col . ' ' . $def);
            }
        }
    }

    /** 4: an employee can be suspended for a while (with a reason and an end date), not only deactivated. */
    private static function step4(): void
    {
        Db::pdo()->exec("ALTER TABLE employees MODIFY status ENUM('active','suspended','inactive') NOT NULL DEFAULT 'active'");
        foreach (['status_note' => 'VARCHAR(255) NULL AFTER status', 'status_until' => 'DATE NULL AFTER status_note'] as $col => $def) {
            if (!self::hasColumn('employees', $col)) {
                Db::pdo()->exec('ALTER TABLE employees ADD COLUMN ' . $col . ' ' . $def);
            }
        }
        Db::pdo()->exec("CREATE TABLE IF NOT EXISTS employee_suspensions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  employee_id INT UNSIGNED NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NULL,                                   -- NULL = still suspended
  note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  KEY ix_susp_emp (employee_id, start_date),
  CONSTRAINT fk_susp_emp FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    /** 3: entrance camera: guard role, QR badge version, face/hand templates, gate log. */
    private static function step3(): void
    {
        Db::pdo()->exec("ALTER TABLE users MODIFY role ENUM('admin','hr','guard') NOT NULL DEFAULT 'hr'");
        if (!self::hasColumn('employees', 'badge_ver')) {
            Db::pdo()->exec('ALTER TABLE employees ADD COLUMN badge_ver INT UNSIGNED NOT NULL DEFAULT 1 AFTER pin_hash');
        }
        Db::pdo()->exec("CREATE TABLE IF NOT EXISTS biometrics (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  employee_id INT UNSIGNED NOT NULL,
  kind ENUM('face','hand') NOT NULL,
  side VARCHAR(5) NULL,
  vec TEXT NOT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  KEY ix_bio_emp (employee_id, kind),
  CONSTRAINT fk_bio_emp FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        Db::pdo()->exec("CREATE TABLE IF NOT EXISTS gate_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  at DATETIME NOT NULL,
  method VARCHAR(10) NOT NULL,
  result VARCHAR(12) NOT NULL,
  employee_id INT UNSIGNED NULL,
  score DECIMAL(6,4) NULL,
  photo VARCHAR(80) NULL,
  user_id INT UNSIGNED NULL,
  KEY ix_gate_time (at),
  KEY ix_gate_emp (employee_id, at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    /** 2: leave requests from the employee portal. */
    private static function step2(): void
    {
        foreach ([
            'decided_at' => 'DATETIME NULL AFTER decided_by',
            'decision_note' => 'VARCHAR(255) NULL AFTER decided_at',
            'requested_by_employee' => 'TINYINT(1) NOT NULL DEFAULT 0 AFTER decision_note',
        ] as $col => $def) {
            if (!self::hasColumn('leaves', $col)) {
                Db::pdo()->exec('ALTER TABLE leaves ADD COLUMN ' . $col . ' ' . $def);
            }
        }
        if (!self::hasIndex('leaves', 'ix_leaves_status')) {
            Db::pdo()->exec('ALTER TABLE leaves ADD KEY ix_leaves_status (status)');
        }
    }
}
