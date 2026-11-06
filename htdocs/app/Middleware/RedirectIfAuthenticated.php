<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;

/** Signed-in users skip the login page. */
final class RedirectIfAuthenticated
{
    public function __invoke(Request $request): ?Response
    {
        return Auth::check() ? Response::redirect(url('/dashboard')) : null;
    }
}
