<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\OperationRepository;
use App\Support\Format;
use DateTimeImmutable;

/**
 * Transactions page: the user's movements, newest first, grouped by day and
 * paginated. Editing happens in the movement dialog. Search, filters, the
 * detail drawer and bulk actions arrive in Sprint 3b.
 */
final class TransactionController
{
    public const PER_PAGE = 50;

    public function index(Request $request): Response
    {
        $userId = (int) Auth::id();
        $operations = new OperationRepository();
        $total = $operations->count($userId);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = filter_var($request->query['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
        $page = min($page, $pages);

        $rows = $operations->page($userId, self::PER_PAGE, ($page - 1) * self::PER_PAGE);
        $days = [];
        foreach ($rows as $row) {
            $days[$row['occurred_on']][] = $row;
        }

        return Response::view('pages/transactions', [
            'title'   => t('nav.transactions'),
            'active'  => 'transactions',
            'total'   => $total,
            'page'    => $page,
            'pages'   => $pages,
            'days'    => $days,
            'labels'  => array_combine(array_keys($days), array_map([self::class, 'dayLabel'], array_keys($days))),
            'scripts' => ['js/transactions.js'],
        ]);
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
        $weekdays = \App\Core\Lang::group('dates.weekdays');
        $weekday = $weekdays[(int) (new DateTimeImmutable($ymd))->format('w')] ?? '';
        return trim($weekday . ' · ' . Format::date($ymd), ' ·');
    }
}
