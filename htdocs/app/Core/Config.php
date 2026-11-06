<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class Config
{
    /** @var array<string, mixed> */
    private static array $items = [];

    /**
     * Loads app/config.php. Only the local Docker environment may fall back
     * to config.example.php; production must have a real config file.
     */
    public static function load(string $dir): void
    {
        $file = $dir . '/config.php';
        if (!is_file($file)) {
            if (getenv('APP_ENV') !== 'local') {
                throw new RuntimeException(
                    'Missing app/config.php. Copy app/config.example.php to app/config.php and fill in the production values.'
                );
            }
            $file = $dir . '/config.example.php';
        }

        $items = require $file;
        if (!is_array($items)) {
            throw new RuntimeException("Config file {$file} must return an array.");
        }
        self::$items = $items;
    }

    /** Dot-notation lookup: Config::get('db.host'). */
    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::$items;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }
        return $value;
    }
}
