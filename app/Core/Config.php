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

    /** The key that signs QR codes and badges: 64 hex characters from the installer; an old or edited config gets one made once and kept in the settings. */
    public static function secret(): string
    {
        $s = (string) self::get('secret', '');
        if (strlen($s) >= 32) {
            return $s;
        }
        $kept = (string) Settings::get('app_secret', '');
        if (strlen($kept) < 32) {
            $kept = bin2hex(random_bytes(32));
            Settings::set('app_secret', $kept);
        }
        return $kept;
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
