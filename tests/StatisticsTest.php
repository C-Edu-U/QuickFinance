<?php

declare(strict_types=1);

use App\Services\Ledger;
use App\Services\RateTable;
use App\Services\Statistics;
use App\Services\StatsFilters;
use App\Services\Valuation;
use Tests\Support\Fixtures;

use function Tests\Support\assertContains;
use function Tests\Support\assertNotContains;
use function Tests\Support\assertSame;
use function Tests\Support\test;

/** Statistics of a user for a custom range, in USD with the stored rates. */
function stats(int $uid, string $from, string $to, array $query = []): Statistics
{
    $f = StatsFilters::fromQuery($query + ['range' => 'custom', 'from' => $from, 'to' => $to], '2026-11-16', null, ['USD', 'COP', 'EUR']);
    $rates = (new App\Services\RateService())->table(['USD', 'COP'], '2026-11-16', $uid);
    return (new Statistics($uid, new Valuation('USD', $rates), $f, 1))->build();
}

/** Rounds every float in a list, for comparisons. */
function r2(array $values): array
{
    return array_map(static fn ($v) => $v === null ? null : round($v, 2), $values);
}

test('statistics: ranges, buckets and the previous range; bad values fall back', function () {
    $today = '2026-11-16';
    $f = static fn (array $q) => StatsFilters::fromQuery($q, $today, '2024-05-03', ['USD', 'BOB']);
    $six = $f([]);
    assertSame(['6m', '2026-06-01', '2026-11-16', 'month'], [$six->range, $six->from, $six->to, $six->bucket()], 'six calendar months by default');
    assertSame(['2026-10-18', 'week'], [$f(['range' => '30d'])->from, $f(['range' => '30d'])->bucket()]);
    assertSame('2026-09-01', $f(['range' => '3m'])->from);
    assertSame('2025-12-01', $f(['range' => '1y'])->from);
    assertSame(['2024-05-03', 'quarter'], [$f(['range' => 'all'])->from, $f(['range' => 'all'])->bucket()], 'from the first data');
    $custom = $f(['range' => 'custom', 'from' => '2026-01-10', 'to' => '2027-05-01']);
    assertSame(['2026-01-10', '2026-11-16'], [$custom->from, $custom->to], 'never past today');
    assertSame('6m', $f(['range' => 'custom', 'from' => '2026-05-01', 'to' => '2026-04-01'])->range, 'from after to');
    assertSame('6m', $f(['range' => 'custom', 'from' => '2026-02-30', 'to' => '2026-04-01'])->range);
    assertSame('6m', $f(['range' => 'decade'])->range);
    assertSame(['all', 'BOB', 'all'], [$f([])->currency, $f(['currency' => 'bob'])->currency, $f(['currency' => 'XXX'])->currency]);
    assertSame([false, true], [$f([])->adjustments, $f(['adjustments' => '1'])->adjustments]);
    assertSame(['2026-04-01', '2026-05-31'], $f(['range' => 'custom', 'from' => '2026-06-01', 'to' => '2026-07-31'])->previous(), 'same length, just before');
    assertSame('/statistics?range=1y&currency=BOB', $f(['range' => '1y'])->url(['currency' => 'BOB']));
    assertSame('/statistics', $f(['range' => '1y'])->url(['range' => '6m']), 'defaults leave the URL');
    assertSame('/statistics?range=custom&from=2026-01-10&to=2026-11-16&compare=income', $custom->url(['compare' => 'income']));
});

test('statistics: money in and out, categories, comparison and net worth over months', function () {
    [$user] = Fixtures::signedIn('Stats Months');
    $uid = (int) $user['id'];
    $usd = reconAccount($uid, 'USD bank');                      // 1,000 since 1 Jan 2001
    $in = static fn (string $amount, string $date, array $x = []) => saveOk($uid, $x + ['type' => 'income', 'account_id' => $usd,
        'amount' => $amount, 'category_id' => categoryId($uid, 'income', 'Salary'), 'occurred_on' => $date]);
    $out = static fn (string $cat, string $amount, string $date, array $x = []) => saveOk($uid, $x + ['type' => 'expense', 'account_id' => $usd,
        'amount' => $amount, 'category_id' => categoryId($uid, 'expense', $cat), 'occurred_on' => $date]);
    // The previous range (31 Dec – 31 Mar): 500 in, 100 out.
    $in('500', '2001-02-10');
    $out('Groceries', '100', '2001-02-15');
    // April to June.
    $in('600', '2001-04-10');
    $out('Groceries', '120', '2001-04-12');
    $out('Fees', '5', '2001-04-20', ['adjustment' => 'fee']);
    $out('Groceries', '80', '2001-05-03');
    $out('Transport', '30', '2001-05-05');
    $in('10', '2001-05-10', ['adjustment' => 'cashback', 'category_id' => categoryId($uid, 'income', 'Other income')]);
    $out('Groceries', '100', '2001-06-01');
    $out('Gifts', '300', '2001-06-02', ['exclude_from_stats' => true]);

    $s = stats($uid, '2001-04-01', '2001-06-30');
    assertSame(['Apr', 'May', 'Jun'], array_map(static fn ($b) => $b['period']->shortLabel(), $s->buckets));
    assertSame([600.0, 330.0, 270.0, 500.0, 100.0], [$s->in, $s->out, $s->saved(), $s->prevIn, $s->prevOut], 'adjustments and fees left out');
    assertSame(-32.5, Statistics::change($s->saved(), $s->savedBefore()));
    assertSame([5.0, 0.0], [$s->fees, $s->converted], 'the fees reading counts every fee');
    assertSame([[600.0, 120.0], [0.0, 110.0], [0.0, 100.0]], array_map(static fn ($b) => [$b['in'], $b['out']], $s->flow));
    assertSame([['Groceries', 300.0], ['Transport', 30.0]], array_map(static fn ($c) => [$c['name'], $c['value']], $s->categories));
    assertSame(['USD'], $s->currencies);
    assertSame([1400.0, 1875.0, 1775.0, 1375.0], r2([$s->worthStart, ...$s->worth]), 'net worth counts everything, statistics or not');
    assertSame([0.0, 0.0, 0.0], r2($s->fx), 'one currency: no exchange-rate effect');
    assertSame(91, count($s->daily));
    assertSame(['2001-06-01', 100.0, 14.29], [$s->daily[61]['date'], $s->daily[61]['value'], round($s->daily[61]['average'], 2)]);
    assertSame([1, 0], [$s->weekdays[0]['day'], $s->weekdays[6]['day']], 'weeks start on Monday');

    // Comparison: June against May and the average since February (four months).
    assertSame(['June 2001', 4], [$s->compareMonth->label(), $s->compareMonths]);
    $g = $s->compare[0];
    assertSame(['Groceries', 100.0, 80.0, 75.0, [0.0, 100.0, 0.0, 120.0, 80.0, 100.0], 100.0],
        [$g['name'], $g['current'], $g['previous'], $g['average'], $g['spark'], $g['share']]);
    assertSame(['Transport', 0.0, 30.0, 7.5], [$s->compare[1]['name'], $s->compare[1]['current'], $s->compare[1]['previous'], $s->compare[1]['average']]);
    assertSame(['Salary'], array_column(stats($uid, '2001-04-01', '2001-06-30', ['compare' => 'income'])->compare, 'name'), 'income side');

    $all = stats($uid, '2001-04-01', '2001-06-30', ['adjustments' => '1']);
    assertSame([610.0, 335.0], [$all->in, $all->out], 'adjustments included on request');
    assertSame('Fees', $all->categories[2]['name']);
});

test('statistics: the exchange-rate effect, and one currency in its own units', function () {
    clearTestRates();
    try {
        // 4,000,000 COP + 1,000 USD since 1 Jan 2001; COP at 4,000 on 31 Jan and 5,000 on 28 Feb.
        [$uid, , $cop] = fxUser('Stats Fx');
        (new Ledger())->save($uid, ['type' => 'expense', 'account_id' => $cop, 'amount' => '400000',
            'category_id' => categoryId($uid, 'expense', 'Groceries'), 'occurred_on' => '2001-02-15']);

        $s = stats($uid, '2001-01-01', '2001-03-31');
        // Jan: opened at 2,000 (a flow), ends at 2,000. Feb: −100 spent, ends at 1,000 + 3,600,000/5,000 = 1,720 → effect −180.
        assertSame([2000.0, 1720.0, 1720.0], r2($s->worth));
        assertSame([0.0, -180.0, 0.0], r2($s->fx));
        assertSame(100.0, $s->out, 'COP spending at its own day');
        assertSame(['COP'], $s->currencies);

        $c = stats($uid, '2001-01-01', '2001-03-31', ['currency' => 'COP']);
        assertSame(['COP', 400000.0, 0], [$c->valuation->base, $c->out, $c->valuation->decimals], 'in pesos');
        assertSame([4000000.0, 3600000.0, 3600000.0], r2($c->worth), 'only the COP account');
        assertSame([0.0, 0.0, 0.0], r2($c->fx));
        assertSame(null, $c->budgets, 'budgets are in the base currency only');
    } finally {
        clearTestRates();
    }
});

test('statistics page: empty for a new user, then every chart with its numbers', function () {
    [$user, $c] = Fixtures::signedIn('Stats Page');
    $uid = (int) $user['id'];
    assertContains('Nothing to show for this range', $c->get('/statistics')->body);

    $usd = reconAccount($uid, 'USD bank');
    saveOk($uid, ['type' => 'income', 'account_id' => $usd, 'amount' => '600', 'category_id' => categoryId($uid, 'income', 'Salary'), 'occurred_on' => '2001-04-10']);
    saveOk($uid, ['type' => 'expense', 'account_id' => $usd, 'amount' => '120', 'category_id' => categoryId($uid, 'expense', 'Groceries'), 'occurred_on' => '2001-04-12']);
    $body = $c->get('/statistics?range=custom&from=2001-04-01&to=2001-06-30')->body;
    assertContains('01/04/2001 – 30/06/2001 · 91 days · by month', $body);
    assertContains('id="savedFig">480<span class="fig-dec">.00</span>', $body);
    foreach (['worthCard', 'flowCard', 'categoriesCard', 'currencyCard', 'dailyCard', 'weekdayCard', 'budgetCard', 'fxCard', 'compareCard'] as $id) {
        assertContains('id="' . $id . '"', $body, $id);
    }
    assertSame(6, substr_count($body, 'class="cf-plot"'), 'six drawn charts; categories and budgets are bar lists');
    assertContains('<tr><th>April 2001</th><td>600.00</td><td>120.00</td><td>480.00</td></tr>', $body, 'the money in and out data table');
    assertContains('<tr><th>June 2001</th><td>1,480.00</td></tr>', $body, 'net worth at the end of June');
    assertContains('href="/statistics?range=custom&amp;from=2001-04-01&amp;to=2001-06-30&amp;compare=income"', $body, 'the comparison switch keeps the range');
    assertContains('category%5B%5D=' . categoryId($uid, 'expense', 'Groceries'), $body, 'a category opens its movements');

    // One currency: in its own units, without budgets or exchange-rate effect.
    $usdOnly = $c->get('/statistics?range=custom&from=2001-04-01&to=2001-06-30&currency=USD')->body;
    assertContains('Only USD', $usdOnly);
    assertContains('Within one currency, rates change nothing.', $usdOnly);
    assertContains('Budgets are kept in USD', $usdOnly);

    // Adjustments: the switch leads to the other view.
    assertContains('data-off="/statistics?range=custom&amp;from=2001-04-01&amp;to=2001-06-30&amp;adjustments=1"', $body);

    [, $other] = Fixtures::signedIn('Stats Other');
    assertContains('Nothing to show for this range', $other->get('/statistics?range=custom&from=2001-04-01&to=2001-06-30')->body, 'another user sees none of it');
});
