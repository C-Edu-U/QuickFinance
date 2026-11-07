<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\HealthController;
use App\Controllers\ModuleController;
use App\Controllers\PasswordController;
use App\Core\Response;
use App\Core\Router;
use App\Middleware\Authenticate;
use App\Middleware\RedirectIfAuthenticated;

/** @var Router $router */

$router->middleware('auth', Authenticate::class);
$router->middleware('guest', RedirectIfAuthenticated::class);

$router->get('/', static fn () => Response::redirect(url('/dashboard')));

// Token-protected, or open to a signed-in admin.
$router->get('/health', [HealthController::class, 'show']);

$router->group(['guest'], static function (Router $r): void {
    $r->get('/login', [AuthController::class, 'showLogin']);
    $r->post('/login', [AuthController::class, 'login']);
});

// Everything below requires a signed-in user.
$router->group(['auth'], static function (Router $r): void {
    $r->post('/logout', [AuthController::class, 'logout']);
    $r->get('/account/password', [PasswordController::class, 'show']);
    $r->post('/account/password', [PasswordController::class, 'update']);

    // Placeholder pages for every module not built yet. Each sprint replaces
    // its line here with the real controller.
    foreach (require APP_PATH . '/navigation.php' as $item) {
        if (isset($item['id'])) {
            $id = $item['id'];
            $r->get($item['path'], static fn () => (new ModuleController())->placeholder($id));
        }
    }
});
