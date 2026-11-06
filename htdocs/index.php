<?php

declare(strict_types=1);

use App\Core\Request;

/** @var App\Core\Router $router */
$router = require __DIR__ . '/app/bootstrap.php';

$router->dispatch(Request::fromGlobals());
