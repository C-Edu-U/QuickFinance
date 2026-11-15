<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Lang;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\AccountRepository;
use App\Repositories\CategoryRepository;
use App\Repositories\CurrencyRepository;
use App\Repositories\OperationRepository;
use App\Services\PeriodTotals;
use App\Services\TransactionFilters;
use App\Services\Valuation;
use App\Support\Format;
use DateTimeImmutable;

/**
 * Transactions page: the user's movements, filtered from the query string,
 * newest first, grouped by day (or not) and paginated. Editing happens in
 * the movement dialog.
 */
final class TransactionController
{
    public const PER_PAGE = 50;

    public function index(Request $request): Response
    {
        $userId = (int) Auth::id();
        $today = Format::today();
        $filters = TransactionFilters::fromQuery($request->query);
        $operations = new OperationRepository();

        $all = $operations->count($userId);
        $total = $filters->isActive() ? $operations->countFiltered($userId, $filters, $today) : $all;
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = filter_var($request->query['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
        $page = min($page, $pages);

        $rows = $operations->search($userId, $filters, $today, self::PER_PAGE, ($page - 1) * self::PER_PAGE);
        $days = [];
        foreach ($rows as $row) {
            $days[$row['occurred_on']][] = $row;
        }

        // Accounts and categories include archived ones: old movements still use them.
        $accountRepo = new AccountRepository();
        $categoryRepo = new CategoryRepository();
        $accounts = array_merge($accountRepo->forUser($userId), $accountRepo->forUser($userId, archived: true));
        $categories = array_merge($categoryRepo->forUser($userId), $categoryRepo->archivedForUser($userId));

        // Period totals and day nets in the base currency (derived, display only).
        $valuation = Valuation::forUser(Auth::user() ?? []);
        $totals = PeriodTotals::from($all > 0 ? $operations->sumsByDay($userId, $filters, $today) : [], $valuation);

        return Response::view('pages/transactions', [
            'title'      => t('nav.transactions'),
            'active'     => 'transactions',
            'valuation'  => $valuation,
            'totals'     => $totals,
            'all'        => $all,
            'total'      => $total,
            'page'       => $page,
            'pages'      => $pages,
            'rows'       => $rows,
            'days'       => $days,
            'labels'     => array_combine(array_keys($days), array_map([self::class, 'dayLabel'], array_keys($days))),
            'filters'    => $filters,
            'accounts'   => $accounts,
            'categories' => $categories,
            'currencies' => (new CurrencyRepository())->forUser($userId),
            'tagNames'   => (new \App\Repositories\TagRepository())->names($userId),
            'views'      => (new \App\Repositories\SavedViewRepository())->forUser($userId),
            'scripts'    => ['js/transactions.js'],
        ]);
    }

    /**
     * The detail panel's contents for one movement, as an HTML fragment
     * (server-formatted like the list). Another user's id is 404.
     */
    public function detail(Request $request, string $id): Response
    {
        $userId = (int) Auth::id();
        $row = ctype_digit($id) ? (new OperationRepository())->row($userId, (int) $id) : null;
        if ($row === null) {
            return Response::html('', 404);
        }
        $card = $row['card_id'] !== null ? (new \App\Repositories\CardRepository())->find($userId, (int) $row['card_id']) : null;
        $valuation = Valuation::forUser(Auth::user() ?? []);
        $date = (string) $row['occurred_on'];
        return Response::view('partials/movement-detail', [
            'r'         => $row,
            'card'      => $card,
            'filters'   => new TransactionFilters(),
            'valuation' => $valuation,
            'inBase'    => $row['currency_code'] === $valuation->base ? null
                : $valuation->toBase(ltrim((string) $row['amount'], '-'), (string) $row['currency_code'], $date),
            // Market rate of that day, to compare with the applied rate of a conversion.
            'market'    => $row['to_currency_code'] !== null
                ? $valuation->rates->rate((string) $row['currency_code'], (string) $row['to_currency_code'], $date) : null,
        ], null);
    }

    /** 'Today', 'Yesterday', or 'Monday · 14/09/2026' in the user's date style. */
    public static function dayLabel(string $ymd): string
    {
        $today = Format::today();
        if ($ymd === $today) {
            return t('dates.today');
        }
        if ($ymd === (new DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d')) {
            return t('dates.yesterday');
        }
        $weekdays = Lang::group('dates.weekdays');
        $weekday = $weekdays[(int) (new DateTimeImmutable($ymd))->format('w')] ?? '';
        return trim($weekday . ' · ' . Format::date($ymd), ' ·');
    }
}
