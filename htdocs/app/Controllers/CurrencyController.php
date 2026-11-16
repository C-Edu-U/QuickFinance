<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Repositories\CurrencyRepository;
use App\Services\CurrencyReport;
use App\Services\RateService;
use App\Services\ReconcileReport;
use App\Services\Valuation;
use App\Support\Decimal;
use App\Support\Format;
use DateTimeImmutable;

/** Currencies page: holdings per currency, exchange-rate effect, rates, conversions. */
final class CurrencyController
{
    public function index(Request $request): Response
    {
        $user = Auth::user() ?? [];
        $userId = (int) $user['id'];
        $today = Format::today();
        $month = is_string($request->query['month'] ?? null) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $request->query['month'])
            ? $request->query['month'] : substr($today, 0, 7);
        if ($month > substr($today, 0, 7)) {
            $month = substr($today, 0, 7);
        }
        $first = new DateTimeImmutable($month . '-01');
        $from = $first->format('Y-m-d');
        $to = $first->format('Y-m-t');

        $valuation = Valuation::forUser($user);
        $report = (new CurrencyReport($userId, $valuation, $from, $to))->build();

        // Rates of the user's currencies against the base: now and 30 days ago.
        $rates = [];
        $monthAgo = (new DateTimeImmutable($today))->modify('-30 days')->format('Y-m-d');
        foreach ((new CurrencyRepository())->forUser($userId) as $c) {
            if ($c['code'] === $valuation->base) {
                continue;
            }
            $now = $valuation->rates->rate($c['code'], $valuation->base, $today);
            $then = $valuation->rates->rate($c['code'], $valuation->base, $monthAgo);
            $rates[] = [
                'code'     => $c['code'],
                'name'     => $c['name'],
                'decimals' => (int) $c['decimals'],
                'unit'     => $now,
                'inverse'  => $now !== null && $now > 0 ? 1 / $now : null,
                'change'   => $now !== null && $then !== null && $then > 0 ? ($now / $then - 1) * 100 : null,
                'override' => $valuation->rates->hasOverride($c['code'], $today),
                'per_usd'  => $valuation->rates->perUsd($c['code'], $today),
            ];
        }

        return Response::view('pages/currencies', [
            'title'     => t('nav.currencies'),
            'active'    => 'currencies',
            'valuation' => $valuation,
            'report'    => $report,
            'reconcile' => (new ReconcileReport($userId, $valuation))->build(1),
            'rates'     => $rates,
            'overrides' => (new RateService())->overrides($userId),
            'month'     => $month,
            'prevMonth' => $first->modify('-1 month')->format('Y-m'),
            'nextMonth' => $month < substr($today, 0, 7) ? $first->modify('+1 month')->format('Y-m') : null,
            'today'     => $today,
            'scripts'   => ['js/currencies.js'],
        ]);
    }

    /** "Fetch rates now": the latest day plus any missing day of the last week. */
    public function refresh(Request $request): Response
    {
        $service = new RateService();
        $service->ensureLatest();
        $to = RateService::todayUtc();
        $service->backfill((new DateTimeImmutable($to))->modify('-7 days')->format('Y-m-d'), $to, 8);
        $latest = $service->latestDate();
        return Response::json(['ok' => true, 'message' => $latest !== ''
            ? t('currencies.refreshed', ['date' => fmt_date($latest)]) : t('currencies.refresh_failed')]);
    }

    /** The user's own rate for a currency on a day: "1 USD = X units". */
    public function setOverride(Request $request): Response
    {
        $userId = (int) Auth::id();
        $code = strtoupper((string) $request->input('currency_code', ''));
        $date = (string) $request->input('rate_date', '');
        $perUsd = Decimal::normalize((string) $request->input('per_usd', ''));

        $errors = [];
        if (!in_array($code, array_column((new CurrencyRepository())->forUser($userId), 'code'), true) || $code === 'USD') {
            $errors['currency_code'] = t('currencies.errors.currency');
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($d === false || $d->format('Y-m-d') !== $date || $date > Format::today()) {
            $errors['rate_date'] = t('currencies.errors.date');
        }
        if ($perUsd === null || !Decimal::isPositive($perUsd)) {
            $errors['per_usd'] = t('currencies.errors.rate');
        }
        if ($errors !== []) {
            return Response::json(['errors' => $errors], 422);
        }
        (new RateService())->setOverride($userId, $code, $date, $perUsd);
        return Response::json(['ok' => true, 'message' => t('currencies.override_saved', ['code' => $code, 'date' => fmt_date($date)])]);
    }

    public function deleteOverride(Request $request): Response
    {
        $code = strtoupper((string) $request->input('currency_code', ''));
        $date = (string) $request->input('rate_date', '');
        if (!preg_match('/^[A-Z0-9]{2,10}$/', $code) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return Router::error(404, $request);
        }
        (new RateService())->deleteOverride((int) Auth::id(), $code, $date);
        return Response::json(['ok' => true, 'message' => t('currencies.override_deleted', ['code' => $code])]);
    }
}
