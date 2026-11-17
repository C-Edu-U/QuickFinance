<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Services\Notices;
use App\Services\Valuation;

/** The bell in the topbar (JSON): asked for after the page has rendered, so no page waits for it. */
final class NoticeController
{
    public function index(Request $request): Response
    {
        $user = Auth::user() ?? [];
        $items = Notices::for((int) $user['id'], Valuation::forUser($user));
        return Response::json(['count' => count($items), 'items' => $items]);
    }
}
