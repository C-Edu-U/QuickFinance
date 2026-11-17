<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\CurrencyRepository;
use App\Services\Statistics;
use App\Services\StatsFilters;
use App\Services\Valuation;
use App\Support\Format;

/** Statistics over a date range (see StatsFilters for the URL). */
final class StatisticsController
{
    public function index(Request $request): Response
    {
        $user = Auth::user() ?? [];
        $userId = (int) $user['id'];
        $today = Format::today();
        $currencies = (new CurrencyRepository())->forUser($userId);
        $filters = StatsFilters::fromQuery($request->query, $today, self::firstDay($userId), array_column($currencies, 'code'));
        $valuation = Valuation::forUser($user);
        $stats = (new Statistics($userId, $valuation, $filters, (int) ($user['week_start'] ?? 1)))->build();

        return Response::view('pages/statistics', [
            'title'      => t('nav.statistics'),
            'active'     => 'statistics',
            'stats'      => $stats,
            'f'          => $filters,
            'base'       => $valuation->base,
            'currencies' => $currencies,
            'today'      => $today,
            'scripts'    => ['js/statistics.js'],
        ]);
    }

    /** The first day with anything to show: a movement or an account opening. */
    private static function firstDay(int $userId): ?string
    {
        $stmt = Database::connection()->prepare(
            "SELECT LEAST(COALESCE((SELECT MIN(occurred_on) FROM operations WHERE user_id = ?), '9999-12-31'),
                          COALESCE((SELECT MIN(opening_date) FROM accounts WHERE user_id = ?), '9999-12-31'))"
        );
        $stmt->execute([$userId, $userId]);
        $first = (string) $stmt->fetchColumn();
        return $first === '9999-12-31' ? null : $first;
    }
}
