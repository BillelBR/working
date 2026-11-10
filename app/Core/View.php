<?php
declare(strict_types=1);

namespace App\Core;

/** Plain PHP templates in views/. Inside a template use e() for every value that came from a person or the database. */
final class View
{
    public static function render(string $view, array $data = [], ?string $layout = 'layout'): void
    {
        $file = ROOT . '/views/' . $view . '.php';
        $render = static function (string $__file, array $__data): string {
            extract($__data, EXTR_SKIP);
            ob_start();
            require $__file;
            return (string) ob_get_clean();
        };
        $content = $render($file, $data);
        if ($layout === null) {
            echo $content;
            return;
        }
        header('Content-Type: text/html; charset=utf-8');
        echo $render(ROOT . '/views/' . $layout . '.php', $data + ['content' => $content]);
    }
}
