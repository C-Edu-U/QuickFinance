<?php

declare(strict_types=1);

use App\Controllers\ModuleController;
use App\Core\Response;

/** @var App\Core\Router $router */

$router->get('/', static fn () => Response::redirect(url('/dashboard')));

// Placeholder pages for every module not built yet. Each sprint replaces
// its line here with the real controller.
foreach (require APP_PATH . '/navigation.php' as $item) {
    if (isset($item['id'])) {
        $id = $item['id'];
        $router->get($item['path'], static fn () => (new ModuleController())->placeholder($id));
    }
}
