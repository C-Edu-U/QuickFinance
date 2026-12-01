<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Log;
use App\Core\Request;
use App\Core\Response;
use App\Services\AccountExport;
use App\Services\MovementExport;
use App\Services\TransactionFilters;
use App\Services\Valuation;
use App\Support\Format;

/**
 * Downloads of the signed-in user's own data: movements as CSV (all of
 * them, or the Transactions page's current filters) and everything as JSON.
 */
final class ExportController
{
    public function movements(Request $request): Response
    {
        $user = Auth::user() ?? [];
        $today = Format::today();
        Log::event('export.movements', ['filtered' => TransactionFilters::fromQuery($request->query)->isActive()]);
        $csv = (new MovementExport())->csv((int) Auth::id(), TransactionFilters::fromQuery($request->query), $today, Valuation::forUser($user));
        return Response::download($csv, "quickfinance-movements-{$today}.csv", 'text/csv; charset=utf-8');
    }

    public function account(Request $request): Response
    {
        Log::event('export.account');
        $json = (new AccountExport())->json((int) Auth::id());
        return Response::download($json, 'quickfinance-export-' . Format::today() . '.json', 'application/json; charset=utf-8');
    }
}
