<?php

declare(strict_types=1);

/*
 * PSR-4 autoloader: App\Core\Router → app/Core/Router.php.
 * No Composer needed, so the code runs as-is on InfinityFree.
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require __DIR__ . '/helpers.php';
