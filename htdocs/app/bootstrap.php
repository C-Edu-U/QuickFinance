<?php

declare(strict_types=1);

use App\Core\Config;
use App\Core\ErrorHandler;
use App\Core\Lang;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Core\View;

require __DIR__ . '/autoload.php';

define('APP_PATH', __DIR__);
define('STORAGE_PATH', dirname(__DIR__) . '/storage');

// Errors are caught first, so even a broken config produces a logged 500.
ErrorHandler::register(STORAGE_PATH . '/logs');
View::setPath(APP_PATH . '/Views');

Config::load(APP_PATH);
ErrorHandler::setDebug((bool) Config::get('app.debug', false));
date_default_timezone_set((string) Config::get('app.timezone', 'UTC'));

Lang::load(
    APP_PATH . '/lang',
    (string) Config::get('app.locale', 'en'),
    (string) Config::get('app.fallback_locale', 'en')
);

Session::start(Request::detectSecure());

$router = new Router();
require APP_PATH . '/routes.php';

return $router;
