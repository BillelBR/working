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
    public const LATEST = 2;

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
