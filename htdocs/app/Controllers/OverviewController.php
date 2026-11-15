<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Services\Overview;
use App\Services\Period;
use App\Services\Valuation;
use App\Support\Format;

/** The Overview: one period at a glance (?period=week|month|quarter|year&date=Y-m-d). */
final class OverviewController
{
    public function index(Request $request): Response
    {
        $user = Auth::user() ?? [];
        $today = Format::today();
        $period = Period::fromQuery($request->query, $today, (int) ($user['week_start'] ?? 1));
        $valuation = Valuation::forUser($user);

        return Response::view('pages/overview', [
            'title'     => t('nav.dashboard'),
            'active'    => 'dashboard',
            'valuation' => $valuation,
            'overview'  => (new Overview((int) $user['id'], $valuation, $period))->build(),
            'period'    => $period,
            'today'     => $today,
            'scripts'   => ['js/overview.js'],
        ]);
    }
}
