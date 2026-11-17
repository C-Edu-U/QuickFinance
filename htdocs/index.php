<?php

declare(strict_types=1);

use App\Core\Config;
use App\Core\Release;
use App\Core\Request;

/** @var App\Core\Router $router */
$router = require __DIR__ . '/app/bootstrap.php';

// Production answers over HTTPS only (the free certificate is set up in the control panel).
$https = Release::httpsRedirect($_SERVER, (string) Config::get('app.url', ''), (bool) Config::get('app.force_https', false));
if ($https !== null) {
    header('Location: ' . $https, true, 301);
    exit;
}

$router->dispatch(Request::fromGlobals());
