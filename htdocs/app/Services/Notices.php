<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Decimal;
use App\Support\Format;
use DateTimeImmutable;

/**
 * What needs the user's attention right now, derived from the ledger each
 * time (nothing is stored, so a notice disappears when its cause does):
 *
 *   budget     a budget of this month is over its limit, or close to it
 *   reconcile  an account does not match the last balance checked for it
 *   rates      exchange rates are several days old, or missing for a currency
 *
 * Most urgent first: over budget, differences, close to a limit, rates.
 */
final class Notices
{
    /** Rates older than this many days are worth a notice (weekends and holidays are not). */
    public const STALE_DAYS = 4;

    /**
     * @return list<array{kind: string, level: string, title: string, detail: string, url: string}>
     */
    public static function for(int $userId, Valuation $valuation): array
    {
        $today = $valuation->today;
        $month = Period::containing('month', $today, 1);
        $over = $near = $gaps = $rates = [];

        $budgets = (new BudgetReport($userId, $valuation, $month))->build();
        $budgetUrl = url('/budgets');
        foreach ($budgets->rows as $b) {
            if ($b['status'] === 'ok' || $b['available'] === null) {
                continue;
            }
            $figures = ['spent' => $valuation->number($b['spent']), 'limit' => $valuation->number($b['available']), 'code' => $valuation->base];
            if ($b['status'] === 'over') {
                $over[] = ['kind' => 'budget', 'level' => 'debit', 'title' => t('notices.budget_over', ['name' => $b['name']]),
                    'detail' => t('notices.budget_detail', $figures), 'url' => $budgetUrl];
            } else {
                $near[] = ['kind' => 'budget', 'level' => 'flag', 'title' => t('notices.budget_near', ['name' => $b['name'], 'percent' => (int) floor((float) $b['percent'])]),
                    'detail' => t('notices.budget_detail', $figures), 'url' => $budgetUrl];
            }
        }

        foreach ((new ReconcileReport($userId, $valuation))->build(0)->byAccount() as $a) {
            if ($a['status'] !== 'gap') {
                continue;
            }
            $gap = (string) $a['gap'];
            $negative = Decimal::isNegative($gap);
            $gaps[] = ['kind' => 'reconcile', 'level' => 'flag',
                'title'  => t('notices.reconcile', ['name' => $a['name']]),
                'detail' => t('notices.reconcile_detail', [
                    'amount' => ($negative ? '−' : '+') . fmt_number($negative ? Decimal::negate($gap) : $gap, (int) $a['decimals']),
                    'code'   => $a['currency_code'],
                    'date'   => fmt_date((string) $a['check']['checked_on']),
                ]),
                'url' => url('/reconcile')];
        }

        $missing = $valuation->missing();
        if ($missing !== []) {
            $rates[] = ['kind' => 'rates', 'level' => 'flag', 'title' => t('notices.rates_missing', ['codes' => implode(', ', $missing)]),
                'detail' => t('notices.rates_missing_detail'), 'url' => url('/currencies')];
        }
        $latest = $valuation->ratesDate();
        if ($latest !== null && (new DateTimeImmutable($latest))->diff(new DateTimeImmutable($today))->days >= self::STALE_DAYS) {
            $rates[] = ['kind' => 'rates', 'level' => 'flag', 'title' => t('notices.rates_stale', ['date' => Format::date($latest)]),
                'detail' => t('notices.rates_stale_detail'), 'url' => url('/currencies')];
        }

        return array_merge($over, $gaps, $near, $rates);
    }
}
