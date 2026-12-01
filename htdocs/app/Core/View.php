<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;
use Throwable;

/**
 * Plain-PHP templates in app/Views. Kept deliberately close to Blade
 * (layouts, partials, a $content slot) so a later move to Laravel is a
 * syntax change, not a redesign.
 */
final class View
{
    private static string $path = '';

    /** @var array<string, mixed> data available to every view (e.g. the signed-in user) */
    private static array $shared = [];

    public static function setPath(string $path): void
    {
        self::$path = rtrim($path, '/');
    }

    public static function share(string $key, mixed $value): void
    {
        self::$shared[$key] = $value;
    }

    /**
     * Renders app/Views/{view}.php, then wraps it in layouts/{layout}.php
     * with the result available as $content. Pass null for no layout.
     *
     * @param array<string, mixed> $data
     */
    public static function render(string $view, array $data = [], ?string $layout = 'app'): string
    {
        $data += self::$shared;
        $content = self::capture($view, $data);
        if ($layout === null) {
            return $content;
        }
        return self::capture('layouts/' . $layout, ['content' => $content] + $data);
    }

    /** @param array<string, mixed> $data */
    public static function partial(string $name, array $data = []): string
    {
        return self::capture('partials/' . $name, $data);
    }

    /** @param array<string, mixed> $__data */
    private static function capture(string $__view, array $__data): string
    {
        $__file = self::$path . '/' . $__view . '.php';
        if (!is_file($__file)) {
            throw new RuntimeException("View not found: {$__view}");
        }

        extract($__data, EXTR_SKIP);
        ob_start();
        try {
            include $__file;
        } catch (Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }
}
