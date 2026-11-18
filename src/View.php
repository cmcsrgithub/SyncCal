<?php

declare(strict_types=1);

namespace SyncCal;

final class View
{
    /** @param array<string,mixed> $vars */
    public static function render(string $name, array $vars = [], ?string $layout = null): string
    {
        $file = SYNCCAL_ROOT . '/views/' . $name . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException("View not found: $name");
        }
        $content = (static function () use ($file, $vars): string {
            extract($vars, EXTR_SKIP);
            ob_start();
            require $file;
            return (string) ob_get_clean();
        })();
        if ($layout !== null) {
            return self::render($layout, $vars + ['content' => $content]);
        }
        return $content;
    }
}
