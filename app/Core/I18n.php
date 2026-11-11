<?php
declare(strict_types=1);

namespace App\Core;

/** Arabic (right to left), French and English. Texts live in lang/<code>.php as flat key => text arrays; ":name" is a placeholder. */
final class I18n
{
    public const LANGS = ['ar' => 'العربية', 'fr' => 'Français', 'en' => 'English'];

    private static string $lang = 'en';
    private static array $texts = [];
    private static array $fallback = [];

    public static function init(string $lang): void
    {
        self::$lang = isset(self::LANGS[$lang]) ? $lang : 'en';
        self::$texts = (array) require ROOT . '/lang/' . self::$lang . '.php';
        self::$fallback = self::$lang === 'en' ? self::$texts : (array) require ROOT . '/lang/en.php';
    }

    /** A text in a given language (for a message written in the language of its reader, whatever language the screen uses). */
    public static function in(string $lang, string $key, array $vars = []): string
    {
        static $cache = [];
        $lang = isset(self::LANGS[$lang]) ? $lang : 'en';
        $cache[$lang] ??= (array) require ROOT . '/lang/' . $lang . '.php';
        $s = $cache[$lang][$key] ?? self::$fallback[$key] ?? $key;
        uksort($vars, static fn ($a, $b): int => strlen((string) $b) <=> strlen((string) $a));
        foreach ($vars as $k => $v) {
            $s = str_replace(':' . $k, (string) $v, $s);
        }
        return $s;
    }

    public static function lang(): string
    {
        return self::$lang;
    }

    public static function dir(): string
    {
        return self::$lang === 'ar' ? 'rtl' : 'ltr';
    }

    public static function t(string $key, array $vars = []): string
    {
        $s = self::$texts[$key] ?? self::$fallback[$key] ?? $key;
        uksort($vars, static fn ($a, $b): int => strlen((string) $b) <=> strlen((string) $a));   // ":name" must be replaced before ":n"
        foreach ($vars as $k => $v) {
            $s = str_replace(':' . $k, (string) $v, $s);
        }
        return $s;
    }

    /** Picks the language: ?lang= (remembered in a cookie), then the cookie, then the signed-in user, then the company default. */
    public static function detect(?array $user, string $default): string
    {
        $cookie = $_COOKIE['wk_lang'] ?? '';
        if (isset($user['lang']) && isset(self::LANGS[$user['lang']]) && !isset(self::LANGS[$cookie])) {
            return $user['lang'];
        }
        if (isset(self::LANGS[$cookie])) {
            return $cookie;
        }
        return isset(self::LANGS[$default]) ? $default : 'en';
    }
}
