<?php
declare(strict_types=1);

namespace App\Core;

/** config/config.php is written by the installer: database access and the secret used to sign tokens. */
final class Config
{
    private static ?array $data = null;

    public static function path(): string
    {
        return ROOT . '/config/config.php';
    }

    public static function installed(): bool
    {
        return is_file(self::path());
    }

    public static function all(): array
    {
        if (self::$data === null) {
            self::$data = self::installed() ? (array) require self::path() : [];
        }
        return self::$data;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $v = self::all();
        foreach (explode('.', $key) as $part) {
            if (!is_array($v) || !array_key_exists($part, $v)) {
                return $default;
            }
            $v = $v[$part];
        }
        return $v;
    }
}
